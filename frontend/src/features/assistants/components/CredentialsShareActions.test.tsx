import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { CredentialsShareActions } from './CredentialsShareActions'

const credentials = {
  assistantName: 'Rosa María Aguilar Peña',
  examName: 'Parcial de Cálculo I',
  classroomName: '691A',
  code: 'TMP4999',
  password: 'Xk3pQ7mNd2',
}

/** jsdom no implementa Blob.text(). */
function readBlob(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()

    reader.onload = () => resolve(String(reader.result))
    reader.onerror = () => reject(reader.error)
    reader.readAsText(blob)
  })
}

beforeEach(() => {
  vi.stubEnv('VITE_PUBLIC_APP_URL', 'https://sciem.umss.edu')
})

afterEach(() => {
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
  window.localStorage.clear()
})

describe('CredentialsShareActions — sin menú de compartir del sistema', () => {
  it('ofrece enlaces a WhatsApp y Telegram con el mensaje completo', () => {
    render(<CredentialsShareActions credentials={credentials} />)

    const whatsapp = screen.getByRole('link', { name: 'WhatsApp' })
    const telegram = screen.getByRole('link', { name: 'Telegram' })

    expect(whatsapp.getAttribute('href')).toContain('https://wa.me/?text=')
    expect(decodeURIComponent(whatsapp.getAttribute('href') ?? '')).toContain('Contraseña: Xk3pQ7mNd2')
    expect(telegram.getAttribute('href')).toContain('https://t.me/share/url?')
    expect(whatsapp).toHaveAttribute('rel', 'noopener noreferrer')
    expect(screen.queryByRole('button', { name: 'Compartir' })).not.toBeInTheDocument()
  })

  it('«Copiar todo» deja el mensaje formateado en el portapapeles', async () => {
    const user = userEvent.setup()
    render(<CredentialsShareActions credentials={credentials} />)

    await user.click(screen.getByRole('button', { name: 'Copiar todo' }))

    const copied = await navigator.clipboard.readText()

    expect(copied).toContain('Examen: Parcial de Cálculo I')
    expect(copied).toContain('Ambiente: 691A')
    expect(copied).toContain('Código: TMP4999')
    expect(copied).toContain('Ingreso: https://sciem.umss.edu/login')
    expect(copied).toContain('Válida hasta las 23:59 del día del examen.')
    expect(await screen.findByText('Copiado')).toBeInTheDocument()
  })

  it('avisa si no se pudo copiar', async () => {
    const user = userEvent.setup()
    render(<CredentialsShareActions credentials={credentials} />)
    vi.spyOn(navigator.clipboard, 'writeText').mockRejectedValue(new Error('denegado'))

    await user.click(screen.getByRole('button', { name: 'Copiar todo' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('No se pudo copiar')
  })

  it('«Descargar» entrega un .txt con el código en el nombre y el mensaje dentro', async () => {
    const user = userEvent.setup()
    const createObjectURL = vi.fn(() => 'blob:credenciales')
    const revokeObjectURL = vi.fn()
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL, revokeObjectURL }))
    render(<CredentialsShareActions credentials={credentials} />)

    await user.click(screen.getByRole('button', { name: 'Descargar' }))

    const blob = (createObjectURL.mock.calls[0] as unknown as [Blob])[0]

    expect(blob.type).toBe('text/plain;charset=utf-8')
    expect(await readBlob(blob)).toContain('Contraseña: Xk3pQ7mNd2')
    expect(click).toHaveBeenCalledTimes(1)
    expect(revokeObjectURL).toHaveBeenCalledWith('blob:credenciales')
  })
})

describe('CredentialsShareActions — con navigator.share', () => {
  it('«Compartir» abre el menú del sistema con el mensaje y oculta los enlaces', async () => {
    const user = userEvent.setup()
    const share = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { share }))
    render(<CredentialsShareActions credentials={credentials} />)

    expect(screen.queryByRole('link', { name: 'WhatsApp' })).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Compartir' }))

    await waitFor(() => expect(share).toHaveBeenCalledTimes(1))
    expect(share.mock.calls[0][0].text).toContain('Código: TMP4999')
  })

  it('cerrar el menú de compartir sin elegir nada no muestra errores', async () => {
    const user = userEvent.setup()
    const share = vi.fn().mockRejectedValue(new DOMException('cancelado', 'AbortError'))
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { share }))
    render(<CredentialsShareActions credentials={credentials} />)

    await user.click(screen.getByRole('button', { name: 'Compartir' }))

    await waitFor(() => expect(share).toHaveBeenCalled())
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })
})

describe('CredentialsShareActions — la contraseña no se guarda ni se envía', () => {
  it('no escribe en localStorage ni hace peticiones al compartir, copiar o descargar', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi.fn()
    vi.stubGlobal('fetch', fetchSpy)
    const setItem = vi.spyOn(Storage.prototype, 'setItem')
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: vi.fn() }))
    render(<CredentialsShareActions credentials={credentials} />)

    await user.click(screen.getByRole('button', { name: 'Copiar todo' }))
    await user.click(screen.getByRole('button', { name: 'Descargar' }))

    expect(setItem).not.toHaveBeenCalled()
    expect(JSON.stringify(window.localStorage)).not.toContain('Xk3pQ7mNd2')
    expect(fetchSpy).not.toHaveBeenCalled()
  })
})
