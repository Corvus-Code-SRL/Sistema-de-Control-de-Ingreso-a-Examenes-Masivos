import { useEffect, useState, type ReactNode } from 'react'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { ENTRY_CONTROL_SEARCH } from './studentSearchSource'
import { SuggestionList, SuggestionMessage } from './SuggestionList'
import { SuggestionPanel } from './SuggestionPanel'

interface Props {
  examId: number
  query: string
  disabled: boolean
  onSelect: (student: StudentMatch) => void
  searchSource?: StudentSearchSource
  /** El campo del código SIS, al que se ancla el panel. */
  children: ReactNode
}

export function IdentifierSuggestions({
  examId, query, disabled, onSelect, searchSource = ENTRY_CONTROL_SEARCH, children,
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

  const searched = searchedQuery === query
  const open = !disabled && query.length >= minLength && query !== selectedQuery && (loading || error !== null || searched)

  return (
    <SuggestionPanel field={children} open={open} label={`Resultados por ${label}`}>
      {loading && <SuggestionMessage>{`Buscando por ${label}…`}</SuggestionMessage>}
      {error && <SuggestionMessage error>{error}</SuggestionMessage>}
      {!loading && searched && !error && matches.length === 0 && (
        <SuggestionMessage>{`No hay coincidencias por ${label}.`}</SuggestionMessage>
      )}
      {searched && matches.length > 0 && (
        <SuggestionList
          label={`Sugerencias por ${label}`}
          matches={matches}
          onPick={(student) => {
            setSelectedQuery(student.cod_sis)
            setMatches([])
            onSelect(student)
          }}
        />
      )}
    </SuggestionPanel>
  )
}
