import { useCallback, useSyncExternalStore } from 'react'

/** Donde no existe `matchMedia` (pruebas, navegadores muy viejos) ninguna consulta se cumple. */
const mediaList = (query: string) => typeof window.matchMedia === 'function' ? window.matchMedia(query) : null

/** Resultado de una consulta de medios, ya correcto en el primer render. */
export function useMediaQuery(query: string): boolean {
  const subscribe = useCallback((onChange: () => void) => {
    const list = mediaList(query)
    list?.addEventListener('change', onChange)
    return () => list?.removeEventListener('change', onChange)
  }, [query])

  return useSyncExternalStore(subscribe, () => mediaList(query)?.matches ?? false)
}
