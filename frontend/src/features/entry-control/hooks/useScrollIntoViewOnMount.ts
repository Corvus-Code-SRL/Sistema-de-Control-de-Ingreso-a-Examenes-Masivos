import { useEffect, useRef, type RefObject } from 'react'

const REDUCED_MOTION = '(prefers-reduced-motion: reduce)'

/**
 * Desplaza la vista hasta el final del elemento cuando este aparece, para que sus botones de acción queden a la
 * vista (en el celular, bajo el teclado y el formulario ya ocultos). Respeta `prefers-reduced-motion`: con esa
 * preferencia el salto es inmediato.
 */
export function useScrollIntoViewOnMount<T extends HTMLElement>(): RefObject<T> {
  const ref = useRef<T>(null)

  useEffect(() => {
    const element = ref.current

    if (element === null || typeof element.scrollIntoView !== 'function') return

    const reduceMotion = typeof window.matchMedia === 'function' && window.matchMedia(REDUCED_MOTION).matches

    element.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'end' })
  }, [])

  return ref
}
