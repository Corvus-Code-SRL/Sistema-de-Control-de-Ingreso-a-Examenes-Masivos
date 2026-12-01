import { useEffect, useState } from 'react'
import { SearchInput } from '@/components/common/SearchInput'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { ENTRY_CONTROL_SEARCH } from './studentSearchSource'
import { SuggestionPanel } from './SuggestionPanel'
import { Label } from '@/components/ui/label'

interface Props {
  examId: number
  onSelect: (student: StudentMatch) => void
  disabled: boolean
  searchSource?: StudentSearchSource
}

export function StudentSearch({ examId, onSelect, disabled, searchSource = ENTRY_CONTROL_SEARCH }: Props) {
  const [query, setQuery] = useState('')
  const [matches, setMatches] = useState<StudentMatch[]>([])
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const [searchedQuery, setSearchedQuery] = useState<string | null>(null)

  useEffect(() => {
    if (disabled || query.trim().length < 2) {
      setMatches([])
      setError(null)
      setSearchedQuery(null)
      setLoading(false)
      return
    }
    setMatches([])
    setSearchedQuery(null)
    setLoading(false)
    const controller = new AbortController()
    const timer = window.setTimeout(async () => {
      setLoading(true)
      try {
        const found = await searchSource.byName(examId, query.trim(), controller.signal)
        if (!controller.signal.aborted) {
          setMatches(found)
          setSearchedQuery(query.trim())
          setError(null)
        }
      } catch (cause) {
        if (!controller.signal.aborted) setError(cause instanceof Error ? cause.message : 'No se pudo buscar.')
      } finally {
        if (!controller.signal.aborted) setLoading(false)
      }
    }, 300)
    return () => { window.clearTimeout(timer); controller.abort() }
  }, [examId, query, disabled, searchSource])

  return (
    <div className="space-y-2">
      <Label htmlFor="student-name">Buscar estudiante por nombre</Label>
      <div className="group/suggest relative">
      <SearchInput id="student-name" value={query} onChange={(event) => { setQuery(event.target.value); setSearchedQuery(null); setMatches([]); setError(null) }} placeholder="Escriba al menos 2 caracteres" autoComplete="off" aria-describedby="student-search-hint" disabled={disabled} />
      {!disabled && (loading || error || matches.length > 0 || searchedQuery === query.trim()) && query.trim().length >= 2 && <SuggestionPanel>
      {loading && <p role="status" className="px-3 py-2 text-sm text-muted-foreground">Buscando…</p>}
      {error && <p role="alert" className="px-3 py-2 text-sm text-danger-fg">{error}</p>}
      {!loading && searchedQuery === query.trim() && !error && matches.length === 0 && <p role="status" className="px-3 py-2 text-sm text-muted-foreground">No hay coincidencias en este examen.</p>}
      {matches.length > 0 && <ul aria-label="Coincidencias de estudiantes" className="sciem-scroll-thin max-h-72 divide-y divide-border overflow-y-auto">
        {matches.slice(0, 5).map((student) => <li key={student.id_estudiante}>
          <button type="button" className="flex w-full flex-wrap items-center justify-between gap-1 px-3 py-2.5 text-left text-base hover:bg-brand-soft md:text-sm focus-visible:bg-brand-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring" onClick={() => { onSelect(student); setQuery(''); setMatches([]) }}>
            <span className="font-medium">{student.nombre_completo}</span><span className="sciem-tnum text-xs text-muted-foreground">{student.cod_sis}</span>
          </button>
        </li>)}
      </ul>}
      </SuggestionPanel>}
      </div>
    </div>
  )
}
