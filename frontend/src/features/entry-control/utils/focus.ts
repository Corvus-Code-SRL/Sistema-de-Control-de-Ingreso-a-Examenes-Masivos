/**
 * Quita el foco al elemento activo (en el celular, cierra el teclado en pantalla).
 *
 * Solo actúa sobre un HTMLElement: `activeElement` puede ser null o un nodo SVG.
 */
export function blurActiveElement(): void {
  const active = document.activeElement

  if (active instanceof HTMLElement) active.blur()
}
