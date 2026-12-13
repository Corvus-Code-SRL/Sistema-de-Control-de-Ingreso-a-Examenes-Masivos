import { MAX_PHOTO_BYTES, MAX_PHOTO_MB, MAX_REPORT_FILES } from '@/config/uploads'

/** Reglas de la evidencia de un reporte: las mismas del servidor (StoreIncidentReportRequest), con sus mensajes. */

export const EVIDENCE_TYPES = ['image/jpeg', 'image/png', 'application/pdf']

export const EVIDENCE_MESSAGES = {
  format: 'Formato no permitido. Use JPG, PNG o PDF.',
  size: `El archivo supera ${MAX_PHOTO_MB} MB.`,
  count: `Puede adjuntar hasta ${MAX_REPORT_FILES} archivos.`,
  tooLarge: `Los archivos pesan demasiado. Adjunte hasta ${MAX_REPORT_FILES} de ${MAX_PHOTO_MB} MB cada uno.`,
} as const

/** Mensaje si el archivo no sirve como evidencia; null si es válido. */
export function evidenceError(file: File): string | null {
  if (!EVIDENCE_TYPES.includes(file.type) || file.size === 0) return EVIDENCE_MESSAGES.format
  if (file.size > MAX_PHOTO_BYTES) return EVIDENCE_MESSAGES.size

  return null
}
