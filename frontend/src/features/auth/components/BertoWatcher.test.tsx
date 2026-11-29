import { act, render } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import bertoEye from '@/assets/logos/berto-capas/berto-ojo.svg'
import { BertoWatcher } from './BertoWatcher'

const media = { finePointer: true, reducedMotion: false }

function stubMedia() {
  vi.stubGlobal('matchMedia', (query: string) => ({
    matches: query.includes('reduced-motion') ? media.reducedMotion : query.includes('pointer: fine') && media.finePointer,
    addEventListener: () => undefined,
    removeEventListener: () => undefined
  }))
}

/** Berto ocupa 60×60 px en la esquina superior izquierda. */
function renderWatcher() {
  const view = render(<BertoWatcher />)
  const eye = view.container.querySelector<HTMLImageElement>(`img[src="${bertoEye}"]`)!

  vi.spyOn(view.container.firstElementChild!, 'getBoundingClientRect').mockReturnValue(new DOMRect(0, 0, 60, 60))

  return eye
}

function moveMouse(clientX: number, clientY: number) {
  act(() => {
    window.dispatchEvent(new PointerEvent('pointermove', { clientX, clientY }))
  })
}

/** Desplazamiento del ojo como [x, y] en porcentaje; [0, 0] si no se movió. */
function gaze(eye: HTMLImageElement): [number, number] {
  const match = eye.style.transform.match(/translate\((-?[\d.]+)%, (-?[\d.]+)%\)/)

  return match ? [Number(match[1]), Number(match[2])] : [0, 0]
}

describe('BertoWatcher — el ojo sigue al mouse', () => {
  beforeEach(() => {
    media.finePointer = true
    media.reducedMotion = false
    stubMedia()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('si el mouse está abajo, mira hacia abajo', () => {
    const eye = renderWatcher()

    moveMouse(32, 500)

    const [x, y] = gaze(eye)
    expect(y).toBeGreaterThan(0)
    expect(Math.abs(x)).toBeLessThan(y)
  })

  it('si el mouse está arriba a la izquierda, mira hacia allí', () => {
    const eye = renderWatcher()

    moveMouse(-400, -400)

    const [x, y] = gaze(eye)
    expect(x).toBeLessThan(0)
    expect(y).toBeLessThan(0)
  })

  it('el ojo nunca se sale del lente, aunque el mouse esté muy lejos', () => {
    const eye = renderWatcher()

    moveMouse(5000, 0)
    const [far] = gaze(eye)
    moveMouse(50000, 0)

    expect(gaze(eye)[0]).toBe(far)
  })

  it('tras un rato sin mover el mouse, vuelve a mirar solo', () => {
    vi.useFakeTimers()
    const eye = renderWatcher()

    moveMouse(32, 500)
    act(() => {
      vi.advanceTimersByTime(3000)
    })

    expect(gaze(eye)).toEqual([0, 0])
  })

  it('con pantalla táctil no sigue el dedo', () => {
    media.finePointer = false
    const eye = renderWatcher()

    moveMouse(32, 500)

    expect(gaze(eye)).toEqual([0, 0])
  })

  it('con movimiento reducido no sigue al mouse', () => {
    media.reducedMotion = true
    const eye = renderWatcher()

    moveMouse(32, 500)

    expect(gaze(eye)).toEqual([0, 0])
  })
})
