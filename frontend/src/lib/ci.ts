/**
 * Formato del carnet de identidad, el mismo que valida el backend (App\Support\Identity\CiNumber).
 *
 * El CI solo se escribe para que el servidor lo compare: nunca se guarda, no se vuelve a mostrar y no viene en
 * ninguna respuesta. Número: solo dígitos. Complemento opcional de hasta 2 caracteres: después de un guion
 * («7894561-1B») o, si empieza con letra, pegado al número («7894561B»). Número y complemento suman a lo sumo 12.
 */
export const CI_MAX_TOTAL_LENGTH = 12
export const CI_COMPLEMENT_MAX_LENGTH = 2

/** Largo máximo del campo de texto: los 12 caracteres más el guion. */
export const CI_INPUT_MAX_LENGTH = CI_MAX_TOTAL_LENGTH + 1

const CI_PATTERN = /^(\d+)(?:-([A-Za-z0-9]{1,2})|([A-Za-z][A-Za-z0-9]?))?$/

/** Quita lo que no puede formar parte de un CI y pone las letras en mayúsculas, mientras se escribe. */
export function normalizeCiInput(value: string): string {
  return value.replace(/[^0-9A-Za-z-]/g, '').toUpperCase().slice(0, CI_INPUT_MAX_LENGTH)
}

/** Verdadero si el texto (no vacío) cumple el formato del CI. */
export function isValidCi(value: string): boolean {
  const match = CI_PATTERN.exec(value.replace(/\s+/g, ''))
  if (match === null) return false

  const complement = match[2] ?? match[3] ?? ''
  return match[1].length + complement.length <= CI_MAX_TOTAL_LENGTH
}
