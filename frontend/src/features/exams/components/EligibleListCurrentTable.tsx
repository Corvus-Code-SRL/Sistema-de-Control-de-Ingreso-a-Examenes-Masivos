import { useMemo, useState } from 'react'
import { AlertCircle, CheckCircle2, XCircle } from 'lucide-react'
import { SearchInput } from '@/components/common/SearchInput'

import { Badge } from '@/components/ui/badge'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'

import type {
  EligibleStudent,
  EligibilityFilter,
  EligibilityStatus,
} from '../types/eligibleList.types'
import { eligibilityLabel, normalizeText } from '../utils/eligibleListUtils'
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group'

interface EligibleListCurrentTableProps {
  students: EligibleStudent[]
  toolbar?: React.ReactNode
}

/**
 * Nómina del examen con su estado de habilitación, de solo lectura. Toda la lista vive en un
 * contenedor con scroll y cabecera fija; el buscador y los filtros trabajan sobre la lista completa.
 */
export function EligibleListCurrentTable({ students, toolbar }: EligibleListCurrentTableProps) {
  const [filter, setFilter] = useState<EligibilityFilter>('todos')
  const [search, setSearch] = useState('')

  const filtered = useMemo(() => {
    const normalizedSearch = normalizeText(search)
    return students.filter((s) => {
      if (filter === 'habilitados') {
        if (s.estado_habilitacion !== 'HABILITADO' && s.estado_habilitacion !== 'CASO_ESPECIAL') {
          return false
        }
      } else if (filter === 'no_habilitados') {
        if (s.estado_habilitacion !== 'NO_HABILITADO') return false
      }
      if (normalizedSearch.length === 0) return true
      return (
        normalizeText(s.nombre_completo).includes(normalizedSearch) ||
        normalizeText(s.codigo_sis).includes(normalizedSearch)
      )
    })
  }, [students, filter, search])

  const counts = useMemo(() => {
    const habilitados = students.filter(
      (s) => s.estado_habilitacion === 'HABILITADO' || s.estado_habilitacion === 'CASO_ESPECIAL'
    ).length
    const noHabilitados = students.filter((s) => s.estado_habilitacion === 'NO_HABILITADO').length
    return { total: students.length, habilitados, noHabilitados }
  }, [students])

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <ToggleGroup
          type="single"
          value={filter}
          // Siempre queda un filtro elegido: tocar el activo no lo desmarca.
          onValueChange={(value) => {
            const next = FILTERS.find((option) => option === value)
            if (next) setFilter(next)
          }}
          aria-label="Filtrar por estado de habilitación"
          className="rounded-lg bg-muted p-1"
        >
          <ToggleGroupItem value="todos" className={FILTER_ITEM}>
            Todos · {counts.total}
          </ToggleGroupItem>
          <ToggleGroupItem value="habilitados" className={FILTER_ITEM}>
            Habilitados · {counts.habilitados}
          </ToggleGroupItem>
          <ToggleGroupItem value="no_habilitados" className={FILTER_ITEM}>
            No habilitados · {counts.noHabilitados}
          </ToggleGroupItem>
        </ToggleGroup>

        <SearchInput
          className="w-full max-w-xs"
          aria-label="Buscar por nombre o código SIS"
          placeholder="Nombre o código SIS"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
        />

        {toolbar && <div className="ml-auto">{toolbar}</div>}
      </div>

      <div
        role="region"
        tabIndex={0}
        aria-label="Lista de estudiantes del examen"
        data-testid="eligible-scroll"
        className="max-h-[60vh] overflow-y-auto overscroll-contain rounded-xl border border-border-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:max-h-96"
      >
        <table className="hidden w-full caption-bottom text-sm md:table">
          <TableHeader>
            <TableRow>
              <StickyHead>Código SIS</StickyHead>
              <StickyHead>Estudiante</StickyHead>
              <StickyHead>Grupo</StickyHead>
              <StickyHead>Estado</StickyHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {filtered.map((student) => (
              <TableRow key={student.id_estudiante}>
                <TableCell className="sciem-tnum">{student.codigo_sis}</TableCell>
                <TableCell className="font-medium">{student.nombre_completo}</TableCell>
                <TableCell>{student.nombre_grupo}</TableCell>
                <TableCell>
                  <StatusBadge estado={student.estado_habilitacion} />
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </table>

        <div className="divide-y divide-border-soft md:hidden">
          {filtered.map((student) => (
            <div key={student.id_estudiante} className="flex items-start gap-2 p-3">
              <div className="flex-1">
                <p className="font-medium">{student.nombre_completo}</p>
                <p className="sciem-tnum text-sm text-muted-foreground">
                  {student.codigo_sis}
                  {student.nombre_grupo && ` · ${student.nombre_grupo}`}
                </p>
              </div>
              <StatusBadge estado={student.estado_habilitacion} />
            </div>
          ))}
        </div>

        {filtered.length === 0 && (
          <div className="p-6 text-center text-sm text-muted-foreground">
            No hay estudiantes que coincidan con los filtros.
          </div>
        )}
      </div>

      <p className="text-xs text-muted-foreground">
        {filtered.length === counts.total
          ? `${counts.total} estudiantes en la lista.`
          : `${filtered.length} de ${counts.total} estudiantes.`}
      </p>
    </div>
  )
}

function StickyHead({ children }: { children: React.ReactNode }) {
  return <TableHead className="sticky top-0 z-10 bg-background shadow-[0_1px_0_0] shadow-border-soft">{children}</TableHead>
}

const FILTERS: readonly EligibilityFilter[] = ['todos', 'habilitados', 'no_habilitados']

const FILTER_ITEM =
  'rounded-md border border-transparent px-3 py-1.5 text-xs data-[state=off]:text-muted-foreground data-[state=off]:hover:text-foreground data-[state=on]:border-border-soft data-[state=on]:bg-background data-[state=on]:text-foreground data-[state=on]:shadow-sm'

function StatusBadge({ estado }: { estado: EligibilityStatus }) {
  const variant =
    estado === 'HABILITADO' ? 'success' : estado === 'NO_HABILITADO' ? 'destructive' : 'warning'

  const Icon =
    estado === 'HABILITADO' ? CheckCircle2 : estado === 'NO_HABILITADO' ? XCircle : AlertCircle

  return (
    <Badge variant={variant}>
      <Icon aria-hidden="true" />
      {eligibilityLabel(estado)}
    </Badge>
  )
}
