/**
 * Fechas y horas en la zona de la sede (Bolivia, UTC-4 todo el año).
 *
 * Los instantes llegan de la API en ISO 8601 (UTC). Mostrarlos con la zona del navegador cambia la hora según
 * dónde esté el dispositivo; la sede siempre debe ver la hora de la sede. Las funciones devuelven `—` si el valor
 * falta o no es una fecha, en lugar de «Invalid Date».
 */
export const CAMPUS_TIME_ZONE = 'America/La_Paz'

const EMPTY = '—'

const parts = new Intl.DateTimeFormat('en-GB', {
  timeZone: CAMPUS_TIME_ZONE,
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
})

type Fields = Record<'year' | 'month' | 'day' | 'hour' | 'minute', string>

function fieldsOf(value: string | null | undefined): Fields | null {
  if (!value) return null
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return null
  const result: Partial<Fields> = {}
  for (const part of parts.formatToParts(date)) {
    if (part.type in { year: 1, month: 1, day: 1, hour: 1, minute: 1 }) result[part.type as keyof Fields] = part.value
  }
  return result as Fields
}

/** «09:05» */
export function formatCampusTime(value: string | null | undefined): string {
  const fields = fieldsOf(value)
  return fields ? `${fields.hour}:${fields.minute}` : EMPTY
}

/** «13/11/2026» */
export function formatCampusDate(value: string | null | undefined): string {
  const fields = fieldsOf(value)
  return fields ? `${fields.day}/${fields.month}/${fields.year}` : EMPTY
}

/** «13/11/2026 09:05» */
export function formatCampusDateTime(value: string | null | undefined): string {
  const fields = fieldsOf(value)
  return fields ? `${fields.day}/${fields.month}/${fields.year} ${fields.hour}:${fields.minute}` : EMPTY
}

/** «13/11 09:05», para listas donde el año sobra. */
export function formatCampusShortDateTime(value: string | null | undefined): string {
  const fields = fieldsOf(value)
  return fields ? `${fields.day}/${fields.month} ${fields.hour}:${fields.minute}` : EMPTY
}
