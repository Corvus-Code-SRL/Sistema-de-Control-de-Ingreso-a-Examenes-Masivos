const TIME_ZONE = 'America/La_Paz'
const LOCALE = 'es-BO'

function parts(value: Date, options: Intl.DateTimeFormatOptions): Record<string, string> {
  return Object.fromEntries(
    new Intl.DateTimeFormat(LOCALE, { timeZone: TIME_ZONE, ...options })
      .formatToParts(value)
      .map((part) => [part.type, part.value])
  )
}

/** «20/10/2026»: la fecha de un instante ISO 8601 en la hora de La Paz, donde se usa el sistema. */
export function formatDate(iso: string): string {
  const { day, month, year } = parts(new Date(iso), { day: '2-digit', month: '2-digit', year: 'numeric' })

  return `${day}/${month}/${year}`
}

/** «10:03» en 24 horas, hora de La Paz. */
export function formatTime(iso: string): string {
  const { hour, minute } = parts(new Date(iso), { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

  return `${hour}:${minute}`
}

/** «20/10 10:05»: fecha corta y hora, para los hitos del detalle. */
export function formatDayMonthTime(iso: string): string {
  const { day, month } = parts(new Date(iso), { day: '2-digit', month: '2-digit' })

  return `${day}/${month} ${formatTime(iso)}`
}

/** La fecha del examen llega como YYYY-MM-DD, sin zona: se reordena sin pasar por Date. */
export function formatPlainDate(value: string): string {
  const [year, month, day] = value.split('-')

  return year && month && day ? `${day}/${month}/${year}` : value
}

export { formatFileSize } from '@/lib/format'
