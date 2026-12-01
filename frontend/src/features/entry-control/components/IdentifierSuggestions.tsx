import { useEffect, useState } from 'react'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { ENTRY_CONTROL_SEARCH } from './studentSearchSource'
import { SuggestionPanel } from './SuggestionPanel'

interface Props {
  examId: number
  query: string
  disabled: boolean
  onSelect: (student: StudentMatch) => void
  searchSource?: StudentSearchSource
}

export function IdentifierSuggestions({
  examId, query, disabled, onSelect, searchSource = ENTRY_CONTROL_SEARCH,
}: Props) {
  const [matches, setMatches] = useState<StudentMatch[]>([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [searchedQuery, setSearchedQuery] = useState<string | null>(null)
  const [selectedQuery, setSelectedQuery] = useState<string | null>(null)
  const minLength = 3
  const label = 'código SIS'

  useEffect(() => {
    if (selectedQuery !== null && query !== selectedQuery) setSelectedQuery(null)
  }, [query, selectedQuery])

  useEffect(() => {
    if (disabled || query.length < minLength || query === selectedQuery) {
      setMatches([])
      setSearchedQuery(null)
      setError(null)
      setLoading(false)
      return
    }

    setMatches([])
    setSearchedQuery(null)
    setError(null)
    setLoading(false)
    const controller = new AbortController()
    const timer = window.setTimeout(async () => {
      setLoading(true)
      try {
        const found = await searchSource.bySis(examId, query, controller.signal)
        if (!controller.signal.aborted) {
          setMatches(found)
          setSearchedQuery(query)
        }
      } catch (cause) {
        if (!controller.signal.aborted) {
          setError(cause instanceof Error ? cause.message : 'No se pudo buscar.')
        }
      } finally {
        if (!controller.signal.aborted) setLoading(false)
      }
    }, 300)

    return () => { window.clearTimeout(timer); controller.abort() }
  }, [disabled, examId, minLength, query, selectedQuery, searchSource])

  if (disabled || query.length < minLength || query === selectedQuery) return null

  return (
    <SuggestionPanel>
      {loading && <p role="status" className="px-3 py-2 text-xs text-muted-foreground">Buscando por {label}…</p>}
      {error && <p role="alert" className="px-3 py-2 text-xs text-danger-fg">{error}</p>}
      {!loading && searchedQuery === query && !error && matches.length === 0 && (
        <p role="status" className="px-3 py-2 text-xs text-muted-foreground">No hay coincidencias por {label}.</p>
      )}
      {searchedQuery === query && matches.length > 0 && (
        <ul aria-label={`Sugerencias por ${label}`} className="sciem-scroll-thin max-h-72 divide-y divide-border overflow-y-auto">
          {matches.slice(0, 5).map((student) => (
            <li key={student.id_estudiante}>
              <button
                type="button"
                className="flex w-full flex-wrap items-center justify-between gap-1 px-3 py-2.5 text-left text-base hover:bg-brand-soft md:text-sm focus-visible:bg-brand-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
                onClick={() => {
                  setSelectedQuery(student.cod_sis)
                  setMatches([])
                  onSelect(student)
                }}
              >
                <span className="text-sm font-medium">{student.nombre_completo}</span>
                <span className="sciem-tnum text-xs text-muted-foreground">{student.cod_sis}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </SuggestionPanel>
  )
}
