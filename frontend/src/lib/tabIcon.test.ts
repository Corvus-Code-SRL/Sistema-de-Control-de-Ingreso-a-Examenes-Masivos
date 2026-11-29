import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { animateTabIcon } from './tabIcon'

/** Algo más que un ciclo completo de la animación, y el paso con que se la observa. */
const OVER_ONE_CYCLE_MS = 16_000
const SAMPLE_MS = 40
const FRAME_COUNT = 7

const preferences = { dark: false, reducedMotion: false }

function stubMatchMedia() {
  vi.stubGlobal('matchMedia', (query: string) => ({
    get matches() {
      return query.includes('reduced-motion') ? preferences.reducedMotion : preferences.dark
    }
  }))
}

function addIcon(): HTMLLinkElement {
  const link = document.createElement('link')
  link.rel = 'icon'
  link.type = 'image/svg+xml'
  link.setAttribute('href', '/favicon.svg')
  document.head.appendChild(link)

  return link
}

const svgOf = (link: HTMLLinkElement) => decodeURIComponent(link.getAttribute('href') ?? '')

describe('animateTabIcon', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    preferences.dark = false
    preferences.reducedMotion = false
    stubMatchMedia()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.head.innerHTML = ''
  })

  it('pone cada cuadro incrustado, sin pedir archivos al servidor', () => {
    const link = addIcon()
    const stop = animateTabIcon()

    expect(link.getAttribute('href')).toMatch(/^data:image\/svg\+xml,/)
    expect(svgOf(link)).toContain('<svg')

    stop()
  })

  const framesInOneCycle = (link: HTMLLinkElement) => {
    const seen = new Set<string>()

    for (let elapsed = 0; elapsed < OVER_ONE_CYCLE_MS; elapsed += SAMPLE_MS) {
      seen.add(svgOf(link))
      vi.advanceTimersByTime(SAMPLE_MS)
    }

    return seen
  }

  it('cambia de cuadro con el tiempo (mirada y parpadeo)', () => {
    const link = addIcon()
    const stop = animateTabIcon()

    // abierto, izquierda, derecha, entornado, cerrado, revisando y contento.
    expect(framesInOneCycle(link).size).toBe(FRAME_COUNT)

    stop()
  })

  it('usa el borde del tema del navegador, también si cambia en marcha', () => {
    const link = addIcon()
    const stop = animateTabIcon()
    const light = framesInOneCycle(link)

    preferences.dark = true
    // El cambio se aplica desde el cuadro siguiente; el primer ciclo observado lo absorbe.
    framesInOneCycle(link)
    const dark = framesInOneCycle(link)

    expect(dark.size).toBe(FRAME_COUNT)
    for (const frame of dark) {
      expect(frame).toContain('<svg')
      expect(light.has(frame)).toBe(false)
    }

    stop()
  })

  it('al detenerse restaura el icono fijo y no deja temporizadores', () => {
    const link = addIcon()
    const stop = animateTabIcon()

    stop()

    expect(link.getAttribute('href')).toBe('/favicon.svg')
    expect(vi.getTimerCount()).toBe(0)
  })

  it('respeta la preferencia de movimiento reducido', () => {
    preferences.reducedMotion = true
    const link = addIcon()

    animateTabIcon()

    expect(link.getAttribute('href')).toBe('/favicon.svg')
    expect(vi.getTimerCount()).toBe(0)
  })

  it('no hace nada si la página no declara un icono SVG', () => {
    expect(() => animateTabIcon()()).not.toThrow()
    expect(vi.getTimerCount()).toBe(0)
  })
})
