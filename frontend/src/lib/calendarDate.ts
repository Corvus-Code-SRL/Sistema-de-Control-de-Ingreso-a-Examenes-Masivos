/**
 * Fechas de calendario como texto `AAAA-MM-DD`, sin hora ni zona horaria. Las cuentas se hacen en UTC para que
 * ningún huso corra un día. Con años de cuatro cifras, comparar los textos compara las fechas.
 */

/** Primer y último día que se pueden escribir o elegir. Fuera de aquí casi siempre es un año mal tecleado. */
export const FIRST_DATE = '1900-01-01'
export const LAST_DATE = '2100-12-31'

export interface DateParts {
  year: number
  /** 0 (enero) a 11. */
  month: number
  day: number
}

const two = (value: number) => String(value).padStart(2, '0')

function toDate({ year, month, day }: DateParts): Date {
  const date = new Date(Date.UTC(2000, 0, 1))
  date.setUTCFullYear(year, month, day)
  return date
}

function fromDate(date: Date): string {
  return `${String(date.getUTCFullYear()).padStart(4, '0')}-${two(date.getUTCMonth() + 1)}-${two(date.getUTCDate())}`
}

export function toIso(year: number, month: number, day: number): string {
  return fromDate(toDate({ year, month, day }))
}

/** `null` si el texto no es una fecha que exista (por ejemplo, 31 de febrero). */
export function parseIso(value: string): DateParts | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
  if (!match) return null

  const parts = { year: Number(match[1]), month: Number(match[2]) - 1, day: Number(match[3]) }
  return parts.year >= 1000 && fromDate(toDate(parts)) === value ? parts : null
}

/** La fecha de hoy según el reloj del equipo. */
export function todayIso(): string {
  const now = new Date()
  return toIso(now.getFullYear(), now.getMonth(), now.getDate())
}

export function addDays(iso: string, amount: number): string {
  const parts = parseIso(iso)!
  return toIso(parts.year, parts.month, parts.day + amount)
}

/** Suma meses sin saltar de mes: 31 de enero + 1 es el último día de febrero. */
export function addMonths(iso: string, amount: number): string {
  const { year, month, day } = parseIso(iso)!
  const lastDay = toDate({ year, month: month + amount + 1, day: 0 }).getUTCDate()
  return toIso(year, month + amount, Math.min(day, lastDay))
}

/** 0 = lunes … 6 = domingo. */
export function weekdayFromMonday(iso: string): number {
  return (toDate(parseIso(iso)!).getUTCDay() + 6) % 7
}

/** Las seis semanas (lunes a domingo) que cubren el mes; siempre 42 días, para que el alto no cambie. */
export function monthGrid(year: number, month: number): string[] {
  const first = toIso(year, month, 1)
  const start = addDays(first, -weekdayFromMonday(first))
  return Array.from({ length: 42 }, (_, index) => addDays(start, index))
}

export function clampDate(iso: string, min?: string, max?: string): string {
  if (min && iso < min) return min
  if (max && iso > max) return max
  return iso
}

const format = (options: Intl.DateTimeFormatOptions) => {
  const formatter = new Intl.DateTimeFormat('es-BO', { timeZone: 'UTC', ...options })
  return (iso: string) => formatter.format(toDate(parseIso(iso)!))
}

/** «diciembre» */
export const monthName = format({ month: 'long' })
/** «dic» */
export const shortMonthName = format({ month: 'short' })
/** «martes, 1 de diciembre de 2026», para lectores de pantalla. */
export const fullDateName = format({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

/** `AAAA-MM-DD` → `DD/MM/AAAA`; cadena vacía si no es una fecha. */
export function isoToDisplay(iso: string): string {
  const parts = parseIso(iso)
  return parts ? `${two(parts.day)}/${two(parts.month + 1)}/${parts.year}` : ''
}

/** `DD/MM/AAAA` completo, real y entre 1900 y 2100 → `AAAA-MM-DD`; si no, `null`. */
export function displayToIso(text: string): string | null {
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text)
  if (!match) return null

  const iso = `${match[3]}-${match[2]}-${match[1]}`
  return parseIso(iso) && iso >= FIRST_DATE && iso <= LAST_DATE ? iso : null
}

/**
 * Da forma `DD/MM/AAAA` a lo que se escribe: solo cifras, con las barras puestas solas. Al escribir «1/» el día
 * se completa a «01». También acepta pegar `AAAA-MM-DD`. Al borrar no completa nada, para no deshacer el borrado.
 */
export function maskDate(raw: string, deleting = false): string {
  const iso = /^\s*(\d{4}-\d{2}-\d{2})\s*$/.exec(raw)
  if (iso && parseIso(iso[1])) return isoToDisplay(iso[1])

  const segments = raw.split(/\D+/)
  const digits = segments
    .map((segment, index) =>
      !deleting && index < 2 && index < segments.length - 1 && segment.length === 1 ? `0${segment}` : segment
    )
    .join('')
    .slice(0, 8)

  return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/')
}
