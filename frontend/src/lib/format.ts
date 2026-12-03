const LOCALE = 'es-BO'

/** «1,2 MB», «340 KB», «512 B». */
export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`

  const format = (value: number) => value.toLocaleString(LOCALE, { maximumFractionDigits: 1 })

  if (bytes < 1024 * 1024) return `${format(bytes / 1024)} KB`

  return `${format(bytes / (1024 * 1024))} MB`
}

/**
 * Iniciales decorativas de un nombre completo: la del primer nombre y la del penúltimo término
 * (el apellido paterno cuando hay materno): «José Luis Pérez Núñez» → «JP». El nombre completo
 * llega ya unido, así que es una aproximación; la vista las oculta a los lectores de pantalla.
 */
export function initialsOf(fullName: string): string {
  const words = fullName.trim().split(/\s+/).filter(Boolean)
  const surname = words.length >= 3 ? words[words.length - 2] : words[1]

  return `${words[0]?.charAt(0) ?? ''}${surname?.charAt(0) ?? ''}`.toUpperCase() || '?'
}

/** «2026-12-10» → «10/12/2026». Cualquier otro texto se devuelve tal cual. */
export function formatDateShort(value: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
  return match ? `${match[3]}/${match[2]}/${match[1]}` : value
}

/** «2026-12-10» → «10/12» (día y mes, sin año). */
export function formatDayMonth(isoDate: string): string {
  const [, month, day] = isoDate.split('-')
  return `${day}/${month}`
}

/** Iniciales a partir del nombre y el apellido paterno por separado: («Daniela», «Ferrufino») → «DF». */
export function initialsFromNames(firstName?: string | null, lastName?: string | null): string {
  return ((firstName?.[0] ?? '') + (lastName?.[0] ?? '')).toUpperCase()
}
