import { MAX_PHOTO_BYTES, MAX_PHOTO_MB } from '@/config/uploads'
import type { IdentityFieldErrors } from '../types/identityRegistration.types'

/**
 * Validaciones del formulario de HU-069. Son las mismas del servidor (StoreIdentityRegistrationRequest y
 * CiNumber), que las repite: aquí solo sirven para avisar antes de enviar.
 */

export const CI_MAX_LENGTH = 12
export const CI_COMPLEMENT_MAX_LENGTH = 2
export const PHOTO_MAX_BYTES = MAX_PHOTO_BYTES
/** El mismo tope del servidor (config sciem.registro_identidad.foto.max_pixeles). */
export const PHOTO_MAX_PIXELS = 20_000_000
export const PHOTO_TYPES = ['image/jpeg', 'image/png']

export const MESSAGES = {
  confirmacion: 'Confirme que los datos son suyos.',
  ciRequired: 'Ingrese su número de CI.',
  ciDigits: 'El número de CI solo lleva dígitos.',
  ciTooLong: `El CI no puede tener más de ${CI_MAX_LENGTH} caracteres.`,
  complement: 'El complemento solo lleva letras o números (hasta 2).',
  photoRequired: 'Falta la fotografía.',
  photoType: 'Formato no permitido. Use JPG o PNG.',
  photoSize: `La foto supera ${MAX_PHOTO_MB} MB.`,
  photoResolution: 'La foto tiene demasiada resolución (máximo 20 MP). Tómela en el modo normal de la cámara.',
} as const

/** Quita espacios y guiones, como CiNumber en el servidor. */
export function cleanCiPart(value: string): string {
  return value.replace(/[\s -]+/g, '')
}

export function validateCi(numero: string, complemento: string): IdentityFieldErrors {
  const number = cleanCiPart(numero)
  const complement = cleanCiPart(complemento).toUpperCase()

  if (number === '') return { ci_numero: MESSAGES.ciRequired }
  if (!/^[0-9]+$/.test(number)) return { ci_numero: MESSAGES.ciDigits }
  if (complement !== '' && !/^[0-9A-Z]{1,2}$/.test(complement)) return { ci_complemento: MESSAGES.complement }
  if (number.length + complement.length > CI_MAX_LENGTH) return { ci_numero: MESSAGES.ciTooLong }

  return {}
}

/** Revisa el tipo y el peso que informa el navegador. El servidor mira además el contenido real. */
export function validatePhoto(file: File | null): string | null {
  if (!file) return MESSAGES.photoRequired
  if (!PHOTO_TYPES.includes(file.type)) return MESSAGES.photoType
  if (file.size > PHOTO_MAX_BYTES) return MESSAGES.photoSize

  return null
}

/** Si el navegador no puede leer las dimensiones responde false: el servidor lo revisa igual. */
export async function exceedsPhotoResolution(file: File): Promise<boolean> {
  try {
    const image = await createImageBitmap(file)
    const pixels = image.width * image.height
    image.close()

    return pixels > PHOTO_MAX_PIXELS
  } catch {
    return false
  }
}

export function validateForm(input: {
  confirmed: boolean
  ciNumero: string
  ciComplemento: string
  foto: File | null
}): IdentityFieldErrors {
  const errors: IdentityFieldErrors = { ...validateCi(input.ciNumero, input.ciComplemento) }
  const photoError = validatePhoto(input.foto)

  if (!input.confirmed) errors.confirmacion = MESSAGES.confirmacion
  if (photoError) errors.foto = photoError

  return errors
}

/** CI como lo verá en la verificación: «7894561-1B», igual que lo guarda el servidor. */
export function canonicalCi(numero: string, complemento: string): string {
  const complement = cleanCiPart(complemento).toUpperCase()

  return complement === '' ? cleanCiPart(numero) : `${cleanCiPart(numero)}-${complement}`
}

/** «1,8 MB» para la tarjeta de la foto elegida. */
export function formatFileSize(bytes: number): string {
  const megabytes = bytes / (1024 * 1024)

  // A mano, con coma decimal: toLocaleString('es-BO') no da lo mismo en todos los entornos.
  if (megabytes >= 0.1) return `${String(Math.round(megabytes * 10) / 10).replace('.', ',')} MB`

  return `${Math.max(1, Math.round(bytes / 1024))} KB`
}

/** Bolivia no cambia de hora: siempre UTC-4. */
const LA_PAZ_OFFSET_MS = -4 * 60 * 60 * 1000

/** Partes de la fecha en la hora de La Paz, con dos dígitos. Intl con 'es-BO' no los da en todos los entornos. */
function laPazParts(iso: string): { day: string; month: string; year: string; hour: string; minute: string } {
  const local = new Date(new Date(iso).getTime() + LA_PAZ_OFFSET_MS)
  const two = (value: number) => String(value).padStart(2, '0')

  return {
    day: two(local.getUTCDate()),
    month: two(local.getUTCMonth() + 1),
    year: String(local.getUTCFullYear()),
    hour: two(local.getUTCHours()),
    minute: two(local.getUTCMinutes()),
  }
}

/** «28/11/2026 14:05» en la hora de La Paz. */
export function formatDateTime(iso: string): string {
  const { day, month, year, hour, minute } = laPazParts(iso)

  return `${day}/${month}/${year} ${hour}:${minute}`
}

/** «05/12/2026» en la hora de La Paz. */
export function formatExpiry(iso: string): string {
  const { day, month, year } = laPazParts(iso)

  return `${day}/${month}/${year}`
}
