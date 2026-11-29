/** Hay un mouse o un touchpad que apunta y pasa por encima; en pantallas táctiles el dedo no «se acerca». */
export const FINE_POINTER_QUERY = '(hover: hover) and (pointer: fine)'

export const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)'

/** `false` donde no existe `matchMedia` (pruebas, navegadores muy viejos). */
export function matchesMedia(query: string): boolean {
  return typeof window.matchMedia === 'function' && window.matchMedia(query).matches
}
