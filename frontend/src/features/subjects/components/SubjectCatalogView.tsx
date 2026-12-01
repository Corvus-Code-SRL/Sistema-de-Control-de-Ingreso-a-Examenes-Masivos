import { useEffect, useState } from 'react'
import { BookOpen, SearchX } from 'lucide-react'
import { SearchInput } from '@/components/common/SearchInput'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { Card } from '@/components/ui/card'
import { useAdminSubjects } from '../hooks/useAdminSubjects'
import { AdminSubjectsTable } from './AdminSubjectsTable'

const SEARCH_DEBOUNCE_MS = 300

/**
 * Vista Catálogo: lista de solo lectura con búsqueda por código o nombre.
 *
 * No ofrece crear, editar ni borrar: las materias vienen del catálogo institucional.
 */
export function SubjectCatalogView() {
  const [input, setInput] = useState('')
  const [search, setSearch] = useState('')

  useEffect(() => {
    const timer = window.setTimeout(() => setSearch(input.trim()), SEARCH_DEBOUNCE_MS)

    return () => window.clearTimeout(timer)
  }, [input])

  const { subjects, status, error, reload } = useAdminSubjects(search)

  return (
    <div className="space-y-4">
      <SearchInput className="sm:w-96"
        type="search"
        value={input}
        onChange={(event) => setInput(event.target.value)}
        placeholder="Buscar por código o nombre"
        aria-label="Buscar materias"
      />

      <Card className="overflow-hidden p-0">
        {status === 'loading' && <LoadingState rows={5} label="Cargando materias" />}

        {status === 'error' && error && <ErrorState error={error} onRetry={reload} />}

        {status === 'success' && subjects.length === 0 && search === '' && (
          <EmptyState
            icon={BookOpen}
            title="Aún no hay materias registradas"
            description="El catálogo institucional todavía no contiene materias."
          />
        )}

        {status === 'success' && subjects.length === 0 && search !== '' && (
          <EmptyState
            icon={SearchX}
            title="Ninguna materia coincide"
            description="Pruebe con otro código o nombre."
          />
        )}

        {status === 'success' && subjects.length > 0 && <AdminSubjectsTable subjects={subjects} />}
      </Card>
    </div>
  )
}
