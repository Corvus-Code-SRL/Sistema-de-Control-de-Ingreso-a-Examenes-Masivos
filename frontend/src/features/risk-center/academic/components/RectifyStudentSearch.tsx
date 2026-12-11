import { useState, type FormEvent } from 'react'
import { FormField } from '@/components/common/FormField'
import { SearchInput } from '@/components/common/SearchInput'
import { Button } from '@/components/ui/button'
import { validateSearchTerm } from '../utils/rectificationValidators'

interface RectifyStudentSearchProps {
  onSearch: (term: string) => void
  isSearching: boolean
}

const FIELD_ID = 'rectify-student-search'

/** Un solo cuadro para buscar al estudiante por código SIS, carnet de identidad o nombre. */
export function RectifyStudentSearch({ onSearch, isSearching }: RectifyStudentSearchProps) {
  const [term, setTerm] = useState('')
  const [error, setError] = useState<string | null>(null)

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    const message = validateSearchTerm(term)
    setError(message)

    if (message === null) onSearch(term.trim())
  }

  return (
    <form onSubmit={handleSubmit} noValidate aria-label="Buscar estudiante">
      <FormField
        id={FIELD_ID}
        label="Código SIS, CI o nombre del estudiante"
        error={error ?? undefined}
      >
        <div className="flex flex-col gap-2 sm:flex-row">
          <SearchInput
            className="sm:flex-1"
            id={FIELD_ID}
            value={term}
            onChange={(event) => setTerm(event.target.value)}
            maxLength={60}
            autoComplete="off"
            placeholder="Ej.: 202312345 o Pérez"
            aria-invalid={error !== null || undefined}
            aria-describedby={error === null ? undefined : `${FIELD_ID}-ayuda`}
          />

          <Button type="submit" className="sm:w-32" disabled={isSearching}>
            {isSearching ? 'Buscando…' : 'Buscar'}
          </Button>
        </div>
      </FormField>
    </form>
  )
}
