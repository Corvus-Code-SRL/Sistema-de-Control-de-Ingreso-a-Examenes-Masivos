import { isValidCi } from '@/lib/ci'
import { MAX_FIRST_NAMES, MAX_LAST_NAMES } from './temporaryAssistantTexts'
import type { NewTemporaryAssistant, TemporaryAssistantErrors } from '../types/temporaryAssistant.types'

/**
 * Validación del formulario de creación: espejo de StoreTemporaryAssistantRequest del backend.
 *
 * El servidor es quien decide; esta copia solo adelanta el aviso. Si cambia una regla, cámbiela en los dos lugares
 * (App\Rules\ValidCi para el CI; config/sciem.php, bloque auxiliar_temporal, para lo demás).
 */

const NAME_PATTERN = /^[\p{L}][\p{L} .'-]*$/u
const PHONE_PATTERN = /^[0-9+() -]{6,20}$/

export interface TemporaryAssistantDraft {
  nombre: string
  apellidos: string
  ci: string
  telefono: string
  /** Id del ambiente elegido como texto; vacío mientras no se elija. */
  ambiente: string
}

export const EMPTY_DRAFT: TemporaryAssistantDraft = { nombre: '', apellidos: '', ci: '', telefono: '', ambiente: '' }

interface NameRule {
  max: number
  required: string
  tooLong: string
  format: string
}

const FORMAT_HINT = 'solo pueden contener letras, espacios, punto, guion y apóstrofo.'

const NAME_RULES: Record<'nombre' | 'apellidos', NameRule> = {
  nombre: {
    max: MAX_FIRST_NAMES,
    required: 'Ingrese los nombres.',
    tooLong: `Los nombres no pueden superar los ${MAX_FIRST_NAMES} caracteres.`,
    format: `Los nombres ${FORMAT_HINT}`,
  },
  apellidos: {
    max: MAX_LAST_NAMES,
    required: 'Ingrese los apellidos.',
    tooLong: `Los apellidos no pueden superar los ${MAX_LAST_NAMES} caracteres.`,
    format: `Los apellidos ${FORMAT_HINT}`,
  },
}

function nameError(value: string, rule: NameRule): string | undefined {
  if (value === '') return rule.required
  if (value.length > rule.max) return rule.tooLong
  if (!NAME_PATTERN.test(value)) return rule.format

  return undefined
}

/** Errores por campo; vacío si el borrador se puede enviar. `needsClassroom` es verdadero con varios ambientes. */
export function validateDraft(draft: TemporaryAssistantDraft, needsClassroom: boolean): TemporaryAssistantErrors {
  const errors: TemporaryAssistantErrors = {}
  const names = nameError(draft.nombre.trim(), NAME_RULES.nombre)
  const lastNames = nameError(draft.apellidos.trim(), NAME_RULES.apellidos)
  const idCard = draft.ci.trim()
  const phone = draft.telefono.trim()

  if (names) errors.nombre = names
  if (lastNames) errors.apellidos = lastNames
  if (idCard === '') errors.ci = 'Ingrese el CI.'
  else if (!isValidCi(idCard)) errors.ci = 'El CI no tiene un formato válido.'
  if (phone !== '' && !PHONE_PATTERN.test(phone)) errors.telefono = 'El teléfono no tiene un formato válido.'
  if (needsClassroom && draft.ambiente === '') errors.id_ambiente = 'Debe elegir el ambiente del auxiliar temporal.'

  return errors
}

/** Cuerpo de la petición: recortado, con el teléfono vacío como `null` y el ambiente solo si se eligió. */
export function toPayload(draft: TemporaryAssistantDraft): NewTemporaryAssistant {
  return {
    nombre: draft.nombre.trim(),
    apellidos: draft.apellidos.trim(),
    ci: draft.ci.trim(),
    telefono: draft.telefono.trim() === '' ? null : draft.telefono.trim(),
    id_ambiente: draft.ambiente === '' ? null : Number(draft.ambiente),
  }
}
