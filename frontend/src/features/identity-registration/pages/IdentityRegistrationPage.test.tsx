import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith, type RecordedRequest } from '@/test/http'
import { CAMERA_INPUT_ID, PHOTO_INPUT_ID } from '../components/FacePhotoField'
import {
  IDENTITY_REGISTRATION_BASE_PATH,
  IDENTITY_REGISTRATION_PATH,
  IdentityRegistrationPage,
} from './IdentityRegistrationPage'

const TOKEN = 'A'.repeat(43)

const VALID_LINK = {
  data: {
    estado: 'VIGENTE',
    estudiante: { nombre_completo: 'Camila Álvarez Rojas', cod_sis: '202210443' },
    periodo: '2/2026',
    vence_en: '2026-12-05T14:00:00+00:00',
  },
}

function photo(name = 'foto.jpg', type = 'image/jpeg', size = 1024): File {
  const result = new File(['x'], name, { type })
  Object.defineProperty(result, 'size', { value: size })

  return result
}

function renderPage(token = TOKEN) {
  return render(
    <MemoryRouter initialEntries={[token === '' ? IDENTITY_REGISTRATION_BASE_PATH : `/registro-identidad/${token}`]}>
      <Routes>
        <Route path={IDENTITY_REGISTRATION_BASE_PATH} element={<IdentityRegistrationPage />} />
        <Route path={IDENTITY_REGISTRATION_PATH} element={<IdentityRegistrationPage />} />
        <Route path="/login" element={<p>Pantalla de login</p>} />
      </Routes>
    </MemoryRouter>
  )
}

function respond(open: unknown, submit?: (request: RecordedRequest) => { status?: number; body?: unknown }) {
  return mockApiWith((request) => {
    if (request.url.endsWith('/registro-identidad/consultar')) return { body: open }
    if (request.url.endsWith('/registro-identidad') && submit) return submit(request)

    return undefined
  })
}

async function fillValidForm() {
  const user = userEvent.setup()
  await user.click(await screen.findByLabelText('Confirmo que estos datos son míos.'))
  await user.type(screen.getByLabelText(/Número de CI/), '7894561')
  await user.type(screen.getByLabelText('Compl. (opcional)'), '1b')
  fireEvent.change(document.getElementById(PHOTO_INPUT_ID) as HTMLInputElement, { target: { files: [photo()] } })

  return user
}

beforeEach(() => {
  URL.createObjectURL = vi.fn(() => 'blob:foto')
  URL.revokeObjectURL = vi.fn()
})

afterEach(() => {
  vi.unstubAllGlobals()
  window.history.replaceState(null, '', '/')
})

describe('IdentityRegistrationPage', () => {
  it('CA-1 · CA-4: muestra nombre, SIS y período en solo lectura, sin sesión ni token en la URL de la API', async () => {
    const { calls } = respond(VALID_LINK)

    renderPage()

    expect(await screen.findByText('Camila Álvarez Rojas')).toBeInTheDocument()
    expect(screen.getByText('202210443')).toBeInTheDocument()
    expect(screen.getByText('2/2026')).toBeInTheDocument()
    expect(screen.getByText(/Vence el 05\/12\/2026/)).toBeInTheDocument()
    expect(calls[0].url).not.toContain(TOKEN)
    expect(calls[0].body).toEqual({ token: TOKEN })
    expect(calls[0].headers.Authorization).toBeUndefined()
  })

  it('pide no enviar el Referer mientras está abierta', async () => {
    respond(VALID_LINK)
    const { unmount } = renderPage()

    await screen.findByText('Camila Álvarez Rojas')
    expect(document.head.querySelector('meta[name="referrer"]')?.getAttribute('content')).toBe('no-referrer')

    unmount()
    expect(document.head.querySelector('meta[name="referrer"]')).toBeNull()
  })

  it('CA-2: un token mal formado lleva al login sin consultar', async () => {
    const { calls } = respond(VALID_LINK)

    renderPage('corto')

    expect(await screen.findByText('Pantalla de login')).toBeInTheDocument()
    expect(calls).toHaveLength(0)
  })

  it('sin token (p. ej. tras recargar) pide abrir de nuevo el enlace, sin ir al login ni consultar', async () => {
    const { calls } = respond(VALID_LINK)

    renderPage('')

    expect(await screen.findByRole('heading', { name: 'Falta el enlace de registro' })).toBeInTheDocument()
    expect(screen.getByText('Abra de nuevo el enlace que recibió en su correo institucional.')).toBeInTheDocument()
    expect(screen.queryByText('Pantalla de login')).not.toBeInTheDocument()
    expect(screen.queryByLabelText(/Número de CI/)).not.toBeInTheDocument()
    expect(calls).toHaveLength(0)
  })

  it('CA-2: un token que el servidor no reconoce lleva al login', async () => {
    mockApiWith(() => ({ status: 404, body: { message: 'El enlace no es válido.', estado: 'NO_ENCONTRADO' } }))

    renderPage()

    expect(await screen.findByText('Pantalla de login')).toBeInTheDocument()
    expect(screen.queryByText(/Camila/)).not.toBeInTheDocument()
  })

  it('CA-3: enlace vencido sin datos', async () => {
    respond({ data: { estado: 'VENCIDO' } })

    renderPage()

    expect(await screen.findByRole('heading', { name: 'El enlace ya venció' })).toBeInTheDocument()
    expect(screen.queryByLabelText(/Número de CI/)).not.toBeInTheDocument()
  })

  it('CA-11: enlace usado muestra «Registro ya completado» y la fecha de envío, sin datos', async () => {
    respond({ data: { estado: 'USADO', fecha_envio: '2026-11-28T18:05:00+00:00' } })

    renderPage()

    expect(await screen.findByRole('heading', { name: 'Registro ya completado' })).toBeInTheDocument()
    expect(screen.getByText('Enviado el 28/11/2026 14:05')).toBeInTheDocument()
    expect(screen.queryByText(/Camila/)).not.toBeInTheDocument()
    expect(screen.queryByAltText('Su fotografía')).not.toBeInTheDocument()
    expect(screen.queryByText('Foto registrada')).not.toBeInTheDocument()
  })

  it('quita el token de la barra de direcciones y lo sigue usando en las peticiones', async () => {
    window.history.replaceState(null, '', `/registro-identidad/${TOKEN}?utm=x#a`)
    const { calls } = respond(VALID_LINK, () => ({ status: 201, body: { data: { estado: 'REGISTRADO' } } }))
    const user = userEvent.setup()

    renderPage()
    await screen.findByText('Camila Álvarez Rojas')

    expect(window.location.href).not.toContain(TOKEN)
    expect(window.location.pathname).toBe('/registro-identidad')
    expect(window.location.search).toBe('')
    expect(window.location.hash).toBe('')
    expect(calls[0].body).toEqual({ token: TOKEN })

    await user.click(screen.getByLabelText('Confirmo que estos datos son míos.'))
    await user.type(screen.getByLabelText(/Número de CI/), '7894561')
    fireEvent.change(document.getElementById(PHOTO_INPUT_ID) as HTMLInputElement, { target: { files: [photo()] } })
    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    await screen.findByRole('heading', { name: 'Registro recibido' })
    const submitted = calls.find((call) => call.url.endsWith('/registro-identidad'))
    expect(submitted?.url).not.toContain(TOKEN)
    expect(window.location.href).not.toContain(TOKEN)
  })

  it('CA-4 · CA-8: sin confirmar, sin CI y sin foto no avanza y marca cada campo', async () => {
    const { calls } = respond(VALID_LINK)
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'Continuar' }))

    expect(screen.getByText('Confirme que los datos son suyos.')).toBeInTheDocument()
    expect(screen.getByText('Ingrese su número de CI.')).toBeInTheDocument()
    expect(screen.getByText('Falta la fotografía.')).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Revise sus datos' })).not.toBeInTheDocument()
    expect(calls).toHaveLength(1)
  })

  it('CA-4: más de 12 caracteres entre número y complemento', async () => {
    respond(VALID_LINK)
    const user = userEvent.setup()
    renderPage()

    await user.type(await screen.findByLabelText(/Número de CI/), '78945612345')
    await user.type(screen.getByLabelText('Compl. (opcional)'), 'AB')
    await user.click(screen.getByRole('button', { name: 'Continuar' }))

    expect(screen.getByText('El CI no puede tener más de 12 caracteres.')).toBeInTheDocument()
  })

  it('CA-6 · CA-7: rechaza otro formato o más de 9 MB y deja el campo vacío', async () => {
    respond(VALID_LINK)
    renderPage()
    const input = (await screen.findByLabelText(/Fotografía del rostro/)) as HTMLInputElement

    fireEvent.change(input, { target: { files: [photo('foto.gif', 'image/gif')] } })
    expect(screen.getByText('Formato no permitido. Use JPG o PNG.')).toBeInTheDocument()
    expect(screen.queryByAltText('Vista previa de su foto')).not.toBeInTheDocument()

    fireEvent.change(input, { target: { files: [photo('foto.jpg', 'image/jpeg', 9 * 1024 * 1024 + 1)] } })
    expect(screen.getByText('La foto supera 9 MB.')).toBeInTheDocument()
    expect(screen.getByText(/JPG o PNG · hasta 9 MB/)).toBeInTheDocument()
  })

  it('rechaza una foto de más de 20 megapíxeles y dice cómo tomarla', async () => {
    vi.stubGlobal('createImageBitmap', vi.fn(async () => ({ width: 8160, height: 6120, close: vi.fn() })))
    // El navegador no logra reducirla (sin canvas): queda el rechazo de siempre.
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
    respond(VALID_LINK)
    renderPage()
    const input = (await screen.findByLabelText(/Fotografía del rostro/)) as HTMLInputElement

    fireEvent.change(input, { target: { files: [photo()] } })

    expect(
      await screen.findByText('La foto tiene demasiada resolución (máximo 20 MP). Tómela en el modo normal de la cámara.')
    ).toBeInTheDocument()
    expect(screen.queryByAltText('Vista previa de su foto')).not.toBeInTheDocument()
  })

  it('acepta una foto de más de 20 megapíxeles si el navegador puede reducirla', async () => {
    vi.stubGlobal('createImageBitmap', vi.fn(async () => ({ width: 8160, height: 6120, close: vi.fn() })))
    const context = vi.spyOn(HTMLCanvasElement.prototype, 'getContext')
      .mockReturnValue({ fillRect: vi.fn(), drawImage: vi.fn() } as never)
    const encode = vi.spyOn(HTMLCanvasElement.prototype, 'toBlob')
      .mockImplementation((done) => done(new Blob(['x'], { type: 'image/jpeg' })))
    respond(VALID_LINK)
    renderPage()
    const input = (await screen.findByLabelText(/Fotografía del rostro/)) as HTMLInputElement

    fireEvent.change(input, { target: { files: [photo('grande.jpg', 'image/jpeg', 4000)] } })

    expect(await screen.findByAltText('Vista previa de su foto')).toBeInTheDocument()
    expect(screen.queryByText(/demasiada resolución/)).not.toBeInTheDocument()

    // El tope de 9 MB sigue midiéndose sobre el archivo elegido, antes de reducirlo.
    encode.mockClear()
    fireEvent.change(input, { target: { files: [photo('enorme.jpg', 'image/jpeg', 9 * 1024 * 1024 + 1)] } })
    expect(screen.getByText('La foto supera 9 MB.')).toBeInTheDocument()
    expect(encode).not.toHaveBeenCalled()

    context.mockRestore()
    encode.mockRestore()
  })

  it('acepta una foto de 12 megapíxeles', async () => {
    vi.stubGlobal('createImageBitmap', vi.fn(async () => ({ width: 4000, height: 3000, close: vi.fn() })))
    respond(VALID_LINK)
    renderPage()
    const input = (await screen.findByLabelText(/Fotografía del rostro/)) as HTMLInputElement

    fireEvent.change(input, { target: { files: [photo()] } })

    expect(await screen.findByAltText('Vista previa de su foto')).toBeInTheDocument()
  })

  it('CA-8: muestra la vista previa y permite cambiarla', async () => {
    respond(VALID_LINK)
    renderPage()
    await fillValidForm()

    expect(screen.getByAltText('Vista previa de su foto')).toHaveAttribute('src', 'blob:foto')
    expect(screen.getByRole('button', { name: 'Tomar otra' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Elegir otra' })).toBeInTheDocument()
  })

  it('ofrece tomar la foto con la cámara frontal o elegirla de la galería', async () => {
    respond(VALID_LINK)
    renderPage()

    expect(await screen.findByRole('button', { name: 'Tomar foto' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Elegir de la galería' })).toBeInTheDocument()

    const gallery = screen.getByLabelText(/Fotografía del rostro/)
    const camera = document.getElementById(CAMERA_INPUT_ID) as HTMLInputElement
    expect(gallery).not.toHaveAttribute('capture')
    expect(gallery).toHaveAttribute('accept', 'image/jpeg,image/png')
    expect(camera).toHaveAttribute('capture', 'user')
    expect(camera).toHaveAttribute('accept', 'image/jpeg,image/png')
  })

  it('una foto tomada con la cámara también llega a la vista previa', async () => {
    respond(VALID_LINK)
    renderPage()
    await screen.findByRole('button', { name: 'Tomar foto' })

    fireEvent.change(document.getElementById(CAMERA_INPUT_ID) as HTMLInputElement, { target: { files: [photo()] } })

    expect(screen.getByAltText('Vista previa de su foto')).toBeInTheDocument()
  })

  it('CA-5 · CA-9: «Continuar» muestra la verificación sin guardar y «Volver a editar» conserva lo escrito', async () => {
    const { calls } = respond(VALID_LINK)
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))

    expect(await screen.findByRole('heading', { name: 'Revise sus datos' })).toBeInTheDocument()
    expect(screen.getByText('7894561-1B')).toBeInTheDocument()
    expect(screen.getByAltText('Su fotografía')).toBeInTheDocument()
    expect(calls).toHaveLength(1)

    await user.click(screen.getByRole('button', { name: 'Volver a editar' }))

    expect(screen.getByLabelText(/Número de CI/)).toHaveValue('7894561')
    expect(screen.getByLabelText('Compl. (opcional)')).toHaveValue('1B')
  })

  it('CA-10: «Confirmar y enviar» guarda y muestra «Registro recibido» en solo lectura', async () => {
    const { calls } = respond(VALID_LINK, () => ({ status: 201, body: { data: { estado: 'REGISTRADO' } } }))
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    expect(await screen.findByRole('heading', { name: 'Registro recibido' })).toBeInTheDocument()
    expect(screen.queryByLabelText(/Número de CI/)).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Confirmar y enviar' })).not.toBeInTheDocument()

    const body = calls[1].body as FormData
    expect(body.get('token')).toBe(TOKEN)
    expect(body.get('ci_numero')).toBe('7894561')
    expect(body.get('ci_complemento')).toBe('1B')
    expect(body.get('confirmacion')).toBe('1')
    expect(calls[1].headers.Authorization).toBeUndefined()
  })

  it('CA-12: si el enlace ya se usó, el reintento muestra «Registro ya completado»', async () => {
    respond(VALID_LINK, () => ({ status: 200, body: { data: { estado: 'YA_COMPLETADO' } } }))
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    expect(await screen.findByRole('heading', { name: 'Registro ya completado' })).toBeInTheDocument()
  })

  it('CA-12: sin conexión conserva lo escrito y avisa', async () => {
    respond(VALID_LINK, () => {
      throw new TypeError('Failed to fetch')
    })
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(/Revise su conexión/)
    await user.click(screen.getByRole('button', { name: 'Volver a editar' }))
    expect(screen.getByLabelText(/Número de CI/)).toHaveValue('7894561')
  })

  it('ante un 413 dice que la foto pesa demasiado y conserva lo escrito', async () => {
    respond(VALID_LINK, () => ({ status: 413, body: { message: '' } }))
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'La foto pesa demasiado para el servidor. Tome otra en el modo normal de la cámara.'
    )
    await user.click(screen.getByRole('button', { name: 'Volver a editar' }))
    expect(screen.getByLabelText(/Número de CI/)).toHaveValue('7894561')
  })

  it('CA-3: si venció con el formulario abierto, muestra «El enlace ya venció»', async () => {
    respond(VALID_LINK, () => ({ status: 410, body: { message: 'El enlace ya venció.', estado: 'VENCIDO' } }))
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    expect(await screen.findByRole('heading', { name: 'El enlace ya venció' })).toBeInTheDocument()
  })

  it('un error del servidor vuelve a la captura con el mensaje junto al campo', async () => {
    respond(VALID_LINK, () => ({
      status: 422,
      body: { message: 'Datos inválidos', errors: { foto: ['La foto es muy pequeña. Use una de al menos 240 × 300 píxeles.'] } },
    }))
    renderPage()
    const user = await fillValidForm()

    await user.click(screen.getByRole('button', { name: 'Continuar' }))
    await user.click(await screen.findByRole('button', { name: 'Confirmar y enviar' }))

    await waitFor(() => expect(screen.getByText(/La foto es muy pequeña/)).toBeInTheDocument())
    expect(screen.getByLabelText(/Número de CI/)).toHaveValue('7894561')
  })
})
