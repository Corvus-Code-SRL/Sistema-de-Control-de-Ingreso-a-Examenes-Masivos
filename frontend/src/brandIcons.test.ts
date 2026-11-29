import { existsSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { color, frontendPath } from '@/test/designTokens'

/** Los iconos declarados en `index.html` y en el manifiesto deben existir en `public/`. */

const html = readFileSync(frontendPath('index.html'), 'utf8')
const publicFile = (url: string) => frontendPath('public', url.replace(/^\//, ''))

describe('iconos de la marca', () => {
  const declared = [...html.matchAll(/<link rel="(?:icon|apple-touch-icon|manifest)" href="([^"]+)"/g)].map(
    ([, url]) => url
  )

  it('index.html declara los iconos de pestaña, celular y el manifiesto', () => {
    expect(declared).toEqual(['/favicon.ico', '/favicon.svg', '/apple-touch-icon.png', '/site.webmanifest'])
  })

  it('cada archivo declarado existe y no está vacío', () => {
    for (const url of declared) {
      expect(existsSync(publicFile(url)), url).toBe(true)
      expect(readFileSync(publicFile(url)).length, url).toBeGreaterThan(0)
    }
  })

  // El manifiesto es JSON y no puede leer variables CSS: esta prueba lo mantiene atado a los tokens.
  it('los colores del manifiesto siguen a los tokens de diseño', () => {
    const manifest = JSON.parse(readFileSync(publicFile('/site.webmanifest'), 'utf8')) as Record<string, string>

    expect(manifest.theme_color.toUpperCase()).toBe(color('light', '--sciem-brand').toUpperCase())
    expect(manifest.background_color.toUpperCase()).toBe(color('light', '--sciem-bg-app').toUpperCase())
  })

  it('los iconos del manifiesto existen', () => {
    const manifest = JSON.parse(readFileSync(publicFile('/site.webmanifest'), 'utf8')) as { icons: { src: string }[] }

    expect(manifest.icons.length).toBeGreaterThan(0)
    for (const { src } of manifest.icons) expect(existsSync(publicFile(src)), src).toBe(true)
  })
})

/** Centro del contorno de la cabeza de Berto en las coordenadas de sus dibujos (sin la antena). */
const HEAD_CENTER = { x: 128, y: 130 }

describe('Berto animado (login y menú lateral)', () => {
  const read = (name: string) => readFileSync(frontendPath('src/assets/logos', name), 'utf8')

  it.each(['berto-color-oscuro-animado.svg', 'berto-pequeno-oscuro-animado.svg', 'berto-cuerpo-saludo-oscuro-animado.svg'])(
    '%s mira, parpadea y se detiene si se pide reducir movimiento',
    (name) => {
      const svg = read(name)

      for (const part of ['look', 'lidt', 'lidb']) {
        expect(svg, part).toContain(`class="${part}"`)
        expect(svg, part).toContain(`@keyframes ${part}`)
      }
      expect(svg).toMatch(/@media \(prefers-reduced-motion: reduce\)\{[^}]*animation:none/)
      expect(svg).not.toContain('<script')
    }
  )

  // Junto a «SCIEM» se alinea la caja de la imagen: su centro debe ser el de la cabeza, no el de la
  // cabeza más la antena, o Berto queda más bajo que el texto.
  it.each(['berto-color-oscuro-animado.svg', 'berto-pequeno-oscuro-animado.svg'])(
    '%s está encuadrado sobre el centro de la cabeza',
    (name) => {
      const [x, y, width, height] = read(name).match(/viewBox="([^"]+)"/)![1].split(' ').map(Number)

      expect(x + width / 2).toBeCloseTo(HEAD_CENTER.x, 0)
      expect(y + height / 2).toBeCloseTo(HEAD_CENTER.y, 0)
    }
  )
})

describe('Berto de cuerpo entero (pantalla de ingreso)', () => {
  const svg = readFileSync(frontendPath('src/assets/logos', 'berto-cuerpo-saludo-oscuro-animado.svg'), 'utf8')

  it('saluda con el brazo y flota', () => {
    for (const part of ['wave', 'bob']) {
      expect(svg, part).toContain(`class="${part}"`)
      expect(svg, part).toContain(`@keyframes ${part}`)
    }
  })

  it('solo muestra la expresión normal (sin barrido ni señal de autorizado)', () => {
    expect(svg).toMatch(/\.ex-scan,\.ex-ok\{display:none\}/)
  })
})
