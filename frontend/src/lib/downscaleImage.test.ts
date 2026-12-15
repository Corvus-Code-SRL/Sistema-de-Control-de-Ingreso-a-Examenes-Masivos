import { afterEach, describe, expect, it, vi } from 'vitest'
import { downscaleImage } from './downscaleImage'

const photo = (type = 'image/jpeg', bytes = 5000, name = 'IMG_1.jpg') =>
  new File([new Uint8Array(bytes)], name, { type })

const bitmap = (width: number, height: number) =>
  vi.fn(async () => ({ width, height, close: vi.fn() }))

function stubCanvas(blob: Blob | null = new Blob([new Uint8Array(100)], { type: 'image/jpeg' })) {
  const context = { fillRect: vi.fn(), drawImage: vi.fn() }
  const sizes: number[][] = []
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as never)
  vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (this: HTMLCanvasElement, done) {
    sizes.push([this.width, this.height])
    done(blob)
  })

  return { context, sizes }
}

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('downscaleImage', () => {
  it('reduce una foto grande a 2048 px de lado largo, en JPG y derecha', async () => {
    const open = bitmap(3000, 4000)
    vi.stubGlobal('createImageBitmap', open)
    const { sizes } = stubCanvas()

    const result = await downscaleImage(photo('image/webp', 5000, 'captura.webp'))

    expect(open).toHaveBeenCalledWith(expect.anything(), { imageOrientation: 'from-image' })
    expect(sizes).toEqual([[1536, 2048]])
    expect(result.name).toBe('captura.jpg')
    expect(result.type).toBe('image/jpeg')
    expect(result.size).toBe(100)
  })

  it('no toca una foto que ya es pequeña', async () => {
    vi.stubGlobal('createImageBitmap', bitmap(2048, 1536))
    const file = photo()

    expect(await downscaleImage(file)).toBe(file)
  })

  it('deja al servidor los PNG y los PDF', async () => {
    const open = bitmap(4000, 3000)
    vi.stubGlobal('createImageBitmap', open)

    for (const file of [photo('image/png'), photo('application/pdf')]) {
      expect(await downscaleImage(file)).toBe(file)
    }
    expect(open).not.toHaveBeenCalled()
  })

  it('devuelve el original si el navegador no puede reducirla', async () => {
    const file = photo()

    vi.stubGlobal('createImageBitmap', undefined)
    expect(await downscaleImage(file)).toBe(file)

    vi.stubGlobal('createImageBitmap', vi.fn(async () => Promise.reject(new Error('sin memoria'))))
    expect(await downscaleImage(file)).toBe(file)

    vi.stubGlobal('createImageBitmap', bitmap(4000, 3000))
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
    expect(await downscaleImage(file)).toBe(file)
  })

  it('devuelve el original si el canvas no produce un JPG más liviano', async () => {
    vi.stubGlobal('createImageBitmap', bitmap(4000, 3000))
    const file = photo()

    stubCanvas(null)
    expect(await downscaleImage(file)).toBe(file)

    stubCanvas(new Blob([new Uint8Array(6000)], { type: 'image/jpeg' }))
    expect(await downscaleImage(file)).toBe(file)
  })
})
