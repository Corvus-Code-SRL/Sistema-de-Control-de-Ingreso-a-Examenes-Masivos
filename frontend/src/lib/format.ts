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
