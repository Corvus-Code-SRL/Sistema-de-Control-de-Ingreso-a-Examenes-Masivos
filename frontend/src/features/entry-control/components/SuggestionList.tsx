import { cn } from '@/lib/utils'
import type { StudentMatch } from '../types/entry-control.types'

/** Coincidencias que se listan; es el mismo tope que aplica el backend a cada búsqueda. */
const MAX_SUGGESTIONS = 5

interface SuggestionListProps {
  /** Nombre accesible de la lista. */
  label: string
  matches: StudentMatch[]
  onPick: (student: StudentMatch) => void
}

/** Lista de estudiantes de un `SuggestionPanel`. Nunca elige sola: la persona toca o confirma una opción. */
export function SuggestionList({ label, matches, onPick }: SuggestionListProps) {
  return (
    <ul aria-label={label} className="divide-y divide-border">
      {matches.slice(0, MAX_SUGGESTIONS).map((student) => (
        <li key={student.id_estudiante}>
          <button
            type="button"
            data-suggestion
            className="flex w-full flex-wrap items-center justify-between gap-1 px-3 py-2.5 text-left text-base hover:bg-brand-soft focus-visible:bg-brand-soft focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset md:text-sm"
            onClick={() => onPick(student)}
          >
            <span className="font-medium">{student.nombre_completo}</span>
            <span className="sciem-tnum text-xs text-muted-foreground">{student.cod_sis}</span>
          </button>
        </li>
      ))}
    </ul>
  )
}

interface SuggestionMessageProps {
  children: string
  /** Un fallo de la búsqueda; por defecto es un estado (buscando o sin coincidencias). */
  error?: boolean
}

export function SuggestionMessage({ children, error = false }: SuggestionMessageProps) {
  return (
    <p role={error ? 'alert' : 'status'} className={cn('px-3 py-2 text-sm', error ? 'text-danger-fg' : 'text-muted-foreground')}>
      {children}
    </p>
  )
}
