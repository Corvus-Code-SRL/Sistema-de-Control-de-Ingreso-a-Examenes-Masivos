import { act, cleanup, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { EvidenceLinks } from './EvidenceLink'

const files = [
  { nombre_archivo: 'rostro.jpg', tamano_bytes: 2048, disponible: true, orden: 1 },
  { nombre_archivo: 'material.png', tamano_bytes: 2048, disponible: true, orden: 2 },
  { nombre_archivo: 'acta.pdf', tamano_bytes: 4096, disponible: true, orden: 3 },
]

/** Cada elemento observado entra en pantalla cuando la prueba lo decide. */
let enterViewport: (() => void)[] = []

beforeEach(() => {
  enterViewport = []
  vi.stubGlobal('IntersectionObserver', class {
    constructor(private callback: IntersectionObserverCallback) {}
    observe(target: Element) {
      enterViewport.push(() => this.callback(
        [{ isIntersecting: true, target } as IntersectionObserverEntry],
        this as unknown as IntersectionObserver
      ))
    }
    disconnect() {}
  })
  URL.createObjectURL = vi.fn(() => 'blob:miniatura')
  URL.revokeObjectURL = vi.fn()
})

afterEach(() => {
  // Antes de quitar los dobles: al desmontar, la miniatura libera su dirección local.
  cleanup()
  vi.unstubAllGlobals()
  Reflect.deleteProperty(URL, 'createObjectURL')
  Reflect.deleteProperty(URL, 'revokeObjectURL')
})

const fetcher = () => vi.fn(async (_id: number, _signal?: AbortSignal, order?: number) =>
  new Blob(['x'], { type: order === 3 ? 'application/pdf' : 'image/png' }))

describe('EvidenceLinks', () => {
  it('muestra todos los archivos y numera el texto del enlace', () => {
    render(<EvidenceLinks id={9} evidence={files[0]} files={files} fetcher={fetcher()} label="Descargar evidencia" />)

    expect(screen.getAllByRole('listitem')).toHaveLength(3)
    for (const position of [1, 2, 3]) {
      expect(screen.getByRole('button', { name: `Descargar evidencia ${position} de 3` })).toBeInTheDocument()
    }
  })

  it('descarga las miniaturas solo de las imágenes y recién cuando están a la vista', async () => {
    const load = fetcher()
    const { container } = render(<EvidenceLinks id={9} evidence={files[0]} files={files} fetcher={load} />)

    expect(load).not.toHaveBeenCalled()
    expect(enterViewport).toHaveLength(2)

    act(() => enterViewport.forEach((enter) => enter()))

    await waitFor(() => expect(container.querySelectorAll('img')).toHaveLength(2))
    expect(load.mock.calls.map((call) => call[2])).toEqual([1, 2])
  })

  it('abre el archivo que se toca', async () => {
    const load = fetcher()
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    render(<EvidenceLinks id={9} evidence={files[0]} files={files} fetcher={load} />)

    await userEvent.click(screen.getByRole('button', { name: 'acta.pdf' }))

    await waitFor(() => expect(click).toHaveBeenCalled())
    expect(load).toHaveBeenCalledWith(9, expect.anything(), 3)
  })

  it('sin la lista muestra la evidencia única, como antes', () => {
    render(<EvidenceLinks id={9} evidence={files[0]} fetcher={fetcher()} label="Descargar evidencia" />)

    expect(screen.getByRole('button', { name: 'Descargar evidencia' })).toBeInTheDocument()
    expect(screen.getAllByRole('listitem')).toHaveLength(1)
  })
})
