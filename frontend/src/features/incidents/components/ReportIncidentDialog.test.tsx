import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { mockApiWith } from '@/test/http'
import { REPORT_INCIDENT_FLOW } from '../types/incident.types'
import { ATTEMPT_REPORT_ERRORS } from './reportIncidentMessages'
import { ReportIncidentDialog } from './ReportIncidentDialog'

const context = {
  examId: 7, examName: 'Primer parcial', roomId: 5, attemptId: 30,
  student: { id_estudiante: 19, cod_sis: '202309201', nombre_completo: 'Carlos Rocha' },
  roomName: '691A', reason: 'Identidad dudosa',
}

function setup(postStatus = 201, postBody: unknown = { data: { id_reporte_est: 100, id_intento: 30, estado: 'PENDIENTE' } }) {
  const { calls } = mockApiWith((request) => {
    if (request.url.includes('/tipos-falta')) return { body: { data: [{ id_falta: 4, nombre: 'Suplantación', descripcion: null }] } }
    if (request.url.endsWith('/intentos/30/reporte')) return { status: postStatus, body: postBody }
  })
  const onClose = vi.fn()
  const onReported = vi.fn()
  const view = render(<ReportIncidentDialog context={context} onClose={onClose} onReported={onReported} />)
  return { calls, onClose, onReported, ...view, user: userEvent.setup({ applyAccept: false }) }
}

async function complete(user: ReturnType<typeof userEvent.setup>) {
  await waitFor(() => expect(screen.getByRole('combobox')).toBeEnabled())
  await user.click(screen.getByRole('combobox'))
  await user.click(screen.getByRole('option', { name: 'Suplantación' }))
  await user.type(screen.getByRole('textbox', { name: 'Descripción' }), 'La documentación no coincide con el estudiante.')
}

const posts = (calls: { method: string }[]) => calls.filter((call) => call.method === 'POST')

const evidenceInput = () => screen.getByLabelText('Evidencia (opcional)') as HTMLInputElement

const image = (name: string, type = 'image/jpeg') => new File(['imagen'], name, { type })

function sized(name: string, type: string, size: number): File {
  const file = new File(['x'], name, { type })
  Object.defineProperty(file, 'size', { value: size })
  return file
}

describe('HU-042 ReportIncidentDialog', () => {
  it('precarga los datos del intento y consulta el catálogo real', async () => {
    const { calls } = setup()
    expect(screen.getByText('Carlos Rocha')).toBeInTheDocument()
    expect(screen.getByText('691A')).toBeInTheDocument()
    expect(screen.getByText('Primer parcial')).toBeInTheDocument()
    expect(screen.getByText('Identidad dudosa')).toBeInTheDocument()
    await waitFor(() => expect(screen.getByRole('combobox')).toBeEnabled())
    expect(calls[0].url).toMatch(/\/tipos-falta\?contexto=INGRESO$/)
  })

  it('bloquea el envío sin tipo ni descripción válida', async () => {
    const { user, calls } = setup()
    await waitFor(() => expect(screen.getByRole('button', { name: 'Enviar a revisión' })).toBeEnabled())
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(screen.getByText('Seleccione un tipo de falta.')).toBeInTheDocument()
    expect(screen.getByText('La descripción debe tener entre 10 y 500 caracteres.')).toBeInTheDocument()
    expect(posts(calls)).toHaveLength(0)
  })

  it('envía sin archivo y solo comunica éxito tras la respuesta', async () => {
    const { user, calls, onReported } = setup()
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const request = calls.find((call) => call.method === 'POST')!
    expect(request.body).toBeInstanceOf(FormData)
    const body = request.body as FormData
    expect(body.get('id_tipo_falta')).toBe('4')
    expect(body.has('evidencias[]')).toBe(false)
    expect(body.has('id_estudiante')).toBe(false)
    expect(body.has('estado')).toBe(false)
    expect(request.headers['Content-Type']).toBeUndefined()
  })

  it.each(['image/jpeg', 'image/png', 'application/pdf'])('adjunta evidencia %s', async (type) => {
    const { user, calls, onReported } = setup()
    await complete(user)
    const file = new File(['evidencia'], type === 'application/pdf' ? 'prueba.pdf' : 'prueba.jpg', { type })
    await user.upload(evidenceInput(), file)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const body = calls.find((call) => call.method === 'POST')!.body as FormData
    expect(body.getAll('evidencias[]')).toEqual([file])
  })

  it.each([
    ['otro formato', () => new File(['texto'], 'prueba.txt', { type: 'text/plain' }), 'Formato no permitido. Use JPG, PNG o PDF.'],
    ['un archivo vacío', () => new File([], 'vacio.jpg', { type: 'image/jpeg' }), 'Formato no permitido. Use JPG, PNG o PDF.'],
    ['más de 9 MB', () => sized('grande.pdf', 'application/pdf', 9 * 1024 * 1024 + 1), 'El archivo supera 9 MB.'],
  ])('no agrega %s y explica por qué', async (_, make, message) => {
    const { user } = setup()
    await complete(user)
    await user.upload(evidenceInput(), make())
    expect(screen.getByRole('alert')).toHaveTextContent(message)
    expect(screen.getByText('0 de 3')).toBeInTheDocument()
    expect(screen.queryByRole('list', { name: 'Archivos adjuntos' })).not.toBeInTheDocument()
  })

  it('acepta un archivo de exactamente 9 MB', async () => {
    const { user } = setup()
    await user.upload(evidenceInput(), sized('limite.jpg', 'image/jpeg', 9 * 1024 * 1024))
    expect(screen.getByText('1 de 3')).toBeInTheDocument()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('cancelar no envía un reporte', async () => {
    const { user, calls, onClose } = setup()
    await user.type(screen.getByRole('textbox', { name: 'Descripción' }), 'Descripción sin enviar')
    await user.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(onClose).toHaveBeenCalledOnce()
    expect(posts(calls)).toHaveLength(0)
  })

  it('interpreta un duplicado informado por el servidor', async () => {
    const { user, onReported } = setup(422, { message: 'Ya reportado', errors: { id_intento: ['Ya reportado'] } })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(true))
  })

  it('muestra la validación del servidor junto al campo', async () => {
    const { user, onReported } = setup(422, { errors: { evidencia: ['El archivo no es válido.'] } })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText('El archivo no es válido.')).toBeInTheDocument()
    expect(onReported).not.toHaveBeenCalled()
  })

  it('no expone detalles internos ante un error del servidor', async () => {
    const { user, onReported } = setup(500, { message: 'SQLSTATE datos internos' })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText('No se pudo enviar el reporte. Intente nuevamente.')).toBeInTheDocument()
    expect(screen.queryByText(/SQLSTATE/)).not.toBeInTheDocument()
    expect(onReported).not.toHaveBeenCalled()
  })

  it('bloquea el envío y permite reintentar si falla el catálogo', async () => {
    let failing = true
    mockApiWith(() => failing ? { status: 500 } : { body: { data: [{ id_falta: 4, nombre: 'Suplantación' }] } })
    render(<ReportIncidentDialog context={context} onClose={vi.fn()} onReported={vi.fn()} />)
    const user = userEvent.setup()
    expect(await screen.findByText('No se pudieron cargar los tipos de falta.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Enviar a revisión' })).toBeDisabled()
    failing = false
    await user.click(screen.getByRole('button', { name: 'Reintentar carga' }))
    await waitFor(() => expect(screen.getByRole('button', { name: 'Enviar a revisión' })).toBeEnabled())
  })

  it('permite quitar la evidencia y enviar sin ella', async () => {
    const { user, calls, onReported } = setup()
    await complete(user)
    await user.upload(evidenceInput(), new File(['pdf'], 'prueba.pdf', { type: 'application/pdf' }))
    expect(screen.getByText('prueba.pdf')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Quitar archivo 1' }))
    expect(screen.queryByText('prueba.pdf')).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const body = calls.find((call) => call.method === 'POST')!.body as FormData
    expect(body.has('evidencias[]')).toBe(false)
  })

  it('«Cargar foto» abre los archivos y «Tomar foto», la cámara trasera', async () => {
    const { user } = setup()
    await waitFor(() => expect(screen.getByRole('button', { name: 'Cargar foto' })).toBeEnabled())
    const files = vi.spyOn(evidenceInput(), 'click')
    const camera = document.querySelector('input[capture="environment"]') as HTMLInputElement
    const shutter = vi.spyOn(camera, 'click')
    await user.click(screen.getByRole('button', { name: 'Cargar foto' }))
    expect(files).toHaveBeenCalledOnce()
    expect(shutter).not.toHaveBeenCalled()
    await user.click(screen.getByRole('button', { name: 'Tomar foto' }))
    expect(shutter).toHaveBeenCalledOnce()
    expect(camera.accept).toBe('image/jpeg,image/png')
  })

  it('la sección de fotos empieza con la sugerencia, encima de los botones', () => {
    setup()
    const hint = screen.getByText('Se sugiere tomar foto del rostro de la persona')
    expect(hint).toHaveClass('text-sm', 'font-medium', 'text-info')
    expect(hint.querySelector('svg')).toHaveAttribute('aria-hidden', 'true')
    const button = screen.getByRole('button', { name: 'Tomar foto' })
    expect(hint.compareDocumentPosition(button) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(evidenceInput()).toHaveAccessibleDescription(/rostro de la persona/)
  })

  it('muestra hasta tres archivos con su contador y entonces no deja agregar más', async () => {
    const { user, calls, onReported } = setup()
    await complete(user)
    expect(screen.getByText('0 de 3')).toBeInTheDocument()
    const files = [image('uno.jpg'), image('dos.png', 'image/png'), new File(['pdf'], 'acta.pdf', { type: 'application/pdf' })]
    await user.upload(evidenceInput(), files.slice(0, 1))
    expect(screen.getByText('1 de 3')).toBeInTheDocument()
    await user.upload(evidenceInput(), files.slice(1))
    expect(screen.getByText('3 de 3')).toBeInTheDocument()
    expect(within(screen.getByRole('list', { name: 'Archivos adjuntos' })).getAllByRole('listitem')).toHaveLength(3)
    expect(screen.getByText('acta.pdf')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Tomar foto' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Cargar foto' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const body = calls.find((call) => call.method === 'POST')!.body as FormData
    expect(body.getAll('evidencias[]')).toEqual(files)
  })

  it('si se eligen cuatro agrega tres y avisa', async () => {
    const { user } = setup()
    await user.upload(evidenceInput(), ['1', '2', '3', '4'].map((name) => image(`${name}.jpg`)))
    expect(screen.getByText('3 de 3')).toBeInTheDocument()
    expect(screen.getByRole('alert')).toHaveTextContent('Puede adjuntar hasta 3 archivos.')
    expect(screen.queryByText('4.jpg')).not.toBeInTheDocument()
  })

  it('reemplaza y quita cada archivo sin tocar los demás', async () => {
    const { user, calls, onReported } = setup()
    await complete(user)
    const [first, second, third] = [image('uno.jpg'), image('dos.jpg'), image('tres.jpg')]
    await user.upload(evidenceInput(), [first, second, third])

    const replacement = image('nueva.jpg')
    await user.click(screen.getByRole('button', { name: 'Reemplazar archivo 2' }))
    await user.upload(evidenceInput(), replacement)
    expect(screen.queryByText('dos.jpg')).not.toBeInTheDocument()
    expect(screen.getByText('3 de 3')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Quitar archivo 1' }))
    expect(screen.getByText('2 de 3')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Cargar foto' })).toBeEnabled()

    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const body = calls.find((call) => call.method === 'POST')!.body as FormData
    expect(body.getAll('evidencias[]')).toEqual([replacement, third])
  })

  it('un reemplazo inválido deja el archivo anterior', async () => {
    const { user } = setup()
    await user.upload(evidenceInput(), image('uno.jpg'))
    await user.click(screen.getByRole('button', { name: 'Reemplazar archivo 1' }))
    await user.upload(evidenceInput(), new File(['x'], 'nota.txt', { type: 'text/plain' }))
    expect(screen.getByText('uno.jpg')).toBeInTheDocument()
    expect(screen.getByRole('alert')).toHaveTextContent('Formato no permitido. Use JPG, PNG o PDF.')
  })

  it('muestra el error del servidor de un archivo concreto', async () => {
    const { user } = setup(422, { errors: { 'evidencias.1': ['El archivo supera 9 MB.'] } })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText('El archivo supera 9 MB.')).toBeInTheDocument()
  })

  it('ante un 413 dice que los archivos pesan demasiado y permite reintentar', async () => {
    const { user, onReported } = setup(413, null)
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText('Los archivos pesan demasiado. Adjunte hasta 3 de 9 MB cada uno.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Enviar a revisión' })).toBeEnabled()
    expect(onReported).not.toHaveBeenCalled()
  })

})

describe('HU-037 ReportIncidentDialog desde el ingreso con retraso', () => {
  const lateContext = { ...context, flow: REPORT_INCIDENT_FLOW.LATE_ENTRY, reason: 'El CI no coincide con el registrado' }

  function setupLate(postStatus = 201, postBody: unknown = { data: { id_reporte_est: 101, id_intento: 30, estado: 'PENDIENTE' } }) {
    const { calls } = mockApiWith((request) => {
      if (request.url.includes('/tipos-falta')) return { body: { data: [{ id_falta: 4, nombre: 'Suplantación', descripcion: null }] } }
      if (request.url.endsWith('/retrasos/intentos/30/reporte')) return { status: postStatus, body: postBody }
    })
    const onReported = vi.fn()
    render(<ReportIncidentDialog context={lateContext} onClose={vi.fn()} onReported={onReported} />)
    return { calls, onReported, user: userEvent.setup({ applyAccept: false }) }
  }

  it('muestra el mismo formulario y envía a la ruta del retraso con los mismos campos', async () => {
    const { user, calls, onReported } = setupLate()
    expect(screen.getByText('Datos del intento · no se editan')).toBeInTheDocument()
    expect(screen.getByText('El CI no coincide con el registrado')).toBeInTheDocument()
    expect(screen.queryByLabelText('Retirar al estudiante del examen')).not.toBeInTheDocument()
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))

    await waitFor(() => expect(onReported).toHaveBeenCalledWith(false))
    const request = calls.find((call) => call.method === 'POST')!
    expect(request.url).toMatch(/\/control-ingreso\/examenes\/7\/retrasos\/intentos\/30\/reporte$/)
    const body = request.body as FormData
    expect([...body.keys()].sort()).toEqual(['descripcion', 'id_tipo_falta'])
  })

  it('interpreta el duplicado igual que el control de ingreso', async () => {
    const { user, onReported } = setupLate(422, { message: 'Ya reportado', errors: { id_intento: ['Ya reportado'] } })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    await waitFor(() => expect(onReported).toHaveBeenCalledWith(true))
  })

  it('un 409 indica que el ingreso con retraso ya no está disponible', async () => {
    const { user, onReported } = setupLate(409, { message: 'El examen no está en curso.' })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText(ATTEMPT_REPORT_ERRORS[REPORT_INCIDENT_FLOW.LATE_ENTRY].closed)).toBeInTheDocument()
    expect(onReported).not.toHaveBeenCalled()
  })

  it('el control de ingreso conserva su aviso ante un 409', async () => {
    const { user } = setup(409, { message: 'El control de ingreso no está abierto.' })
    await complete(user)
    await user.click(screen.getByRole('button', { name: 'Enviar a revisión' }))
    expect(await screen.findByText('El control de ingreso ya no está disponible. Actualice la pantalla.')).toBeInTheDocument()
  })
})
