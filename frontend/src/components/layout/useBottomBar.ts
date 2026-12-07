import { useEffect, useRef } from 'react'

/** Alto que ocupan las barras fijas al pie; lo que flota (el cronómetro) se coloca por encima. */
export const BOTTOM_BAR_OFFSET = '--bottom-bar-offset'

const bars = new Map<HTMLElement, number>()

function publish() {
  const height = Math.max(0, ...bars.values())
  if (height > 0) document.documentElement.style.setProperty(BOTTOM_BAR_OFFSET, `${height}px`)
  else document.documentElement.style.removeProperty(BOTTOM_BAR_OFFSET)
}

/**
 * Toda vista con una barra fija al pie la registra con esta referencia. Solo cuenta mientras está fija: la que en
 * pantallas anchas vuelve al flujo de la página no desplaza nada.
 */
export function useBottomBar<T extends HTMLElement>() {
  const ref = useRef<T>(null)

  useEffect(() => {
    const bar = ref.current
    if (!bar) return

    function measure() {
      if (!bar) return
      bars.set(bar, getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0)
      publish()
    }

    measure()
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null
    observer?.observe(bar)
    window.addEventListener('resize', measure)

    return () => {
      observer?.disconnect()
      window.removeEventListener('resize', measure)
      bars.delete(bar)
      publish()
    }
  }, [])

  return ref
}
