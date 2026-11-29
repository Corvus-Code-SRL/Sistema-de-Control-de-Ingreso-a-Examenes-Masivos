/**
 * Anima a Berto en la pestaña (mirada y parpadeo) cambiando el icono cuadro por cuadro: Chrome y Edge
 * no animan favicons GIF. Los cuadros viajan dentro de la compilación como `data:`, así que la
 * animación no le pide nada al servidor.
 */

const frames = import.meta.glob<string>('../assets/logos/pestana/*.svg', {
  query: '?raw',
  import: 'default',
  eager: true
})

type Frame = 'abierto' | 'izquierda' | 'derecha' | 'entornado' | 'cerrado' | 'revisando' | 'contento'

/** Cuadro y milisegundos que permanece en pantalla. */
const SEQUENCE: [Frame, number][] = [
  ['abierto', 2200], ['izquierda', 550], ['derecha', 550], ['abierto', 900],
  ['entornado', 80], ['cerrado', 170], ['entornado', 80], ['abierto', 1700],
  ['entornado', 80], ['cerrado', 150], ['entornado', 80], ['abierto', 1300],
  ['revisando', 700], ['contento', 1400], ['abierto', 3500]
]

function frameUrl(frame: Frame, dark: boolean): string {
  const svg = frames[`../assets/logos/pestana/berto-${frame}-${dark ? 'oscuro' : 'claro'}.svg`]

  return `data:image/svg+xml,${encodeURIComponent(svg)}`
}

/** Devuelve la función que detiene la animación y restaura el icono fijo. */
export function animateTabIcon(): () => void {
  const link = document.querySelector<HTMLLinkElement>('link[rel="icon"][type="image/svg+xml"]')

  if (!link || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches !== false) return () => undefined

  const original = link.getAttribute('href') ?? ''
  const dark = window.matchMedia('(prefers-color-scheme: dark)')
  let step = 0
  let timer: number

  const next = () => {
    const [frame, duration] = SEQUENCE[step++ % SEQUENCE.length]
    link.setAttribute('href', frameUrl(frame, dark.matches))
    timer = window.setTimeout(next, duration)
  }

  next()

  return () => {
    window.clearTimeout(timer)
    link.setAttribute('href', original)
  }
}
