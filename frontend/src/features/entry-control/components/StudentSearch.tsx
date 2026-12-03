import { useEffect, useState } from 'react'
import { SearchInput } from '@/components/common/SearchInput'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { ENTRY_CONTROL_SEARCH } from './studentSearchSource'
import { SuggestionList, SuggestionMessage } from './SuggestionList'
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

  const trimmed = query.trim()
  const searched = searchedQuery === trimmed
  const open = !disabled && trimmed.length >= 2 && (loading || error !== null || matches.length > 0 || searched)

  return (
    <div className="space-y-2">
      <Label htmlFor="student-name">Buscar estudiante por nombre</Label>
      <SuggestionPanel
        open={open}
        label="Resultados por nombre"
        field={
          <SearchInput id="student-name" value={query} onChange={(event) => { setQuery(event.target.value); setSearchedQuery(null); setMatches([]); setError(null) }} placeholder="Escriba al menos 2 caracteres" autoComplete="off" aria-describedby="student-search-hint" disabled={disabled} />
        }
      >
        {loading && <SuggestionMessage>Buscando…</SuggestionMessage>}
        {error && <SuggestionMessage error>{error}</SuggestionMessage>}
        {!loading && searched && !error && matches.length === 0 && <SuggestionMessage>No hay coincidencias en este examen.</SuggestionMessage>}
        {matches.length > 0 && (
          <SuggestionList
            label="Coincidencias de estudiantes"
            matches={matches}
            onPick={(student) => { onSelect(student); setQuery(''); setMatches([]) }}
          />
        )}
      </SuggestionPanel>
    </div>
  )
}
