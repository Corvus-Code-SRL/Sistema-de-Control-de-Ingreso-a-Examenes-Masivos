import { useEffect, useRef } from 'react'
import bertoBase from '@/assets/logos/berto-capas/berto-base.svg'
import bertoEye from '@/assets/logos/berto-capas/berto-ojo.svg'
import bertoLids from '@/assets/logos/berto-capas/berto-parpados.svg'
import { cn } from '@/lib/utils'
import { FINE_POINTER_QUERY, REDUCED_MOTION_QUERY, matchesMedia } from '../lib/media'

/*
 * Medidas del dibujo (docs/branding/logo/kit/animado/capas): las tres capas comparten el encuadre
 * 243×266 que empieza en (6.5, -3), y el lente está centrado en (128, 134).
 */
const FRAME = { x: 6.5, y: -3, width: 243, height: 266 }
const LENS = { x: 128, y: 134 }
/** Lo que el ojo puede desplazarse sin salirse del lente, en unidades del dibujo. */
const MAX_GAZE = { x: 13, y: 10 }
/** Altura de la flotación, en unidades del dibujo. */
const BOB_HEIGHT = 5

/** Centro del ojo como fracción del tamaño de la imagen. */
const EYE_CENTER = { x: (LENS.x - FRAME.x) / FRAME.width, y: (LENS.y - FRAME.y) / FRAME.height }
/** Desplazamiento máximo del ojo en % del tamaño de su capa. */
const MAX_GAZE_PERCENT = { x: (MAX_GAZE.x / FRAME.width) * 100, y: (MAX_GAZE.y / FRAME.height) * 100 }

/** A esta distancia del ojo, en píxeles, ya mira al máximo; más cerca, mira menos. */
const FULL_GAZE_DISTANCE_PX = 240
/** Sin mover el mouse este tiempo, Berto vuelve a mirar por su cuenta. */
const IDLE_MS = 2500

const lookAt = (x: number, y: number) => `translate(${x.toFixed(2)}%, ${y.toFixed(2)}%)`

/** La misma mirada de las versiones animadas: centro, izquierda, derecha y centro, en 8 s. */
const LOOK_AROUND: Keyframe[] = [
  [0, 0],
  [0.14, 0],
  [0.19, -1],
  [0.32, -1],
  [0.4, 1],
  [0.56, 1],
  [0.63, 0],
  [1, 0]
].map(([offset, side]) => ({ offset, easing: 'ease-in-out', transform: lookAt(side * MAX_GAZE_PERCENT.x, 0) }))

const BOB: Keyframe[] = [0, 1, 0].map((up) => ({
  easing: 'ease-in-out',
  transform: `translateY(${((-up * BOB_HEIGHT) / FRAME.height) * 100}%)`
}))

/** `element.animate` no existe en todos los entornos (jsdom). */
function animate(element: HTMLElement, keyframes: Keyframe[], duration: number): Animation | null {
  return typeof element.animate === 'function' ? element.animate(keyframes, { duration, iterations: Infinity }) : null
}

/**
 * Berto del panel de ingreso: flota, parpadea y, con mouse, lo sigue con el ojo (también hacia abajo).
 *
 * Va en tres capas (cabeza, ojo y párpados) para mover solo el ojo. Con pantalla táctil no persigue el
 * dedo: mira a los lados por su cuenta. Si el sistema pide reducir movimiento, se queda quieto.
 */
export function BertoWatcher({ className }: { className?: string }) {
  const boxRef = useRef<HTMLDivElement>(null)
  const eyeRef = useRef<HTMLImageElement>(null)

  useEffect(() => {
    const box = boxRef.current
    const eye = eyeRef.current

    if (box === null || eye === null || matchesMedia(REDUCED_MOTION_QUERY)) return

    const bob = animate(box, BOB, 3400)
    const lookAround = animate(eye, LOOK_AROUND, 8000)
    let idleTimer: number | undefined

    const stop = () => {
      bob?.cancel()
      lookAround?.cancel()
    }

    if (!matchesMedia(FINE_POINTER_QUERY)) return stop

    const rest = () => {
      eye.style.transform = ''
      lookAround?.play()
    }

    const follow = (event: PointerEvent) => {
      const area = box.getBoundingClientRect()
      const dx = event.clientX - (area.left + area.width * EYE_CENTER.x)
      const dy = event.clientY - (area.top + area.height * EYE_CENTER.y)
      const distance = Math.hypot(dx, dy)
      // Dirección hacia el puntero, más intensa cuanto más lejos, sin pasar del borde del lente.
      const reach = distance === 0 ? 0 : Math.min(1, distance / FULL_GAZE_DISTANCE_PX) / distance

      lookAround?.cancel()
      eye.style.transform = lookAt(dx * reach * MAX_GAZE_PERCENT.x, dy * reach * MAX_GAZE_PERCENT.y)
      window.clearTimeout(idleTimer)
      idleTimer = window.setTimeout(rest, IDLE_MS)
    }

    window.addEventListener('pointermove', follow, { passive: true })

    return () => {
      window.removeEventListener('pointermove', follow)
      window.clearTimeout(idleTimer)
      stop()
    }
  }, [])

  return (
    <div ref={boxRef} className={cn('relative', className)}>
      <img src={bertoBase} alt="" className="absolute inset-0 size-full" />
      <img
        ref={eyeRef}
        src={bertoEye}
        alt=""
        className="absolute inset-0 size-full transition-transform duration-100 ease-out motion-reduce:transition-none"
      />
      <img src={bertoLids} alt="" className="absolute inset-0 size-full" />
    </div>
  )
}
