import { SearchX, Users } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { DataPagination } from '@/components/common/DataPagination'
import { EmptyState } from '@/components/common/EmptyState'
import { ExceptionalMark } from '@/components/common/ExceptionalMark'
import { FormSelect, type FormSelectOption } from '@/components/common/FormSelect'
import { LoadingState } from '@/components/common/LoadingState'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import {
  ATTENDANCE_UNASSIGNED_ROOM,
  ATTENDANCE_STUDENT_TYPES,
  type AttendanceStudentType,
  type ExamAttendanceDetailResponse,
  type ExamAttendanceMeta,
  type ExamAttendanceStudent,
} from '../types/examAttendance.types'
import { AttendanceCardList } from './AttendanceCardList'
import { ELIGIBILITY, ENTRY_STATUS, ROOM_ORIGIN } from '../utils/attendanceLabels'
import { ATTENDANCE_FILTER_KEYS, ATTENDANCE_SEARCH_MAX_LENGTH, clearAttendanceFilters } from '../utils/attendanceFilters'

const STUDENT_TYPE_LABELS: Record<AttendanceStudentType, string> = {
  regular: 'Regulares',
  excepcional: 'Excepcionales',
}

const STATISTICS = {
  total: 'Total de estudiantes',
  habilitados: 'Habilitados',
  no_habilitados: 'No habilitados',
  a_tiempo: 'Ingresaron a tiempo',
  con_retraso: 'Ingresaron con retraso',
  pendientes: 'Pendientes',
  ausentes: 'Ausentes',
  expulsados: 'Expulsados',
} satisfies Record<keyof ExamAttendanceMeta['estadisticas'], string>

const HEADERS = ['Código SIS', 'Apellidos y nombres', 'Carrera', 'Grupo', 'Ambiente',
  'Habilitación', 'Estado de ingreso', 'Hora de ingreso']
const ALL = 'todos'
type FilterKey = Exclude<typeof ATTENDANCE_FILTER_KEYS[number], 'q'>

const QUICK_FILTERS = [
  { filter: 'habilitacion', value: 'NO_HABILITADO', label: 'No habilitados', total: 'no_habilitados' },
  { filter: 'expulsados', value: '1', label: 'Expulsados', total: 'expulsados' },
] as const

interface AttendanceFilterSelectProps {
  filter: FilterKey
  label: string
  allLabel: string
  value: string | null
  options: FormSelectOption[]
  onChange: (filter: FilterKey, value: string) => void
}

function AttendanceFilterSelect({ filter, label, allLabel, value, options, onChange }: AttendanceFilterSelectProps) {
  const id = `attendance-${filter}`
  const selected = value === null ? ALL : options.find((option) => option.value === value)?.value

  return (
    <div className="min-w-0 space-y-2">
      <Label htmlFor={id}>{label}</Label>
      <FormSelect
        id={id}
        value={selected}
        placeholder="Filtro no disponible"
        options={[{ value: ALL, label: allLabel }, ...options]}
        onValueChange={(next) => onChange(filter, next === ALL ? '' : next)}
      />
    </div>
  )
}

export function ExamAttendanceRoster({ detail, isUpdating }: {
  detail: ExamAttendanceDetailResponse
  isUpdating: boolean
}) {
  const [params, setParams] = useSearchParams()
  const { data, meta } = detail
  const { filtros, estadisticas } = meta
  const hasFilters = ATTENDANCE_FILTER_KEYS.some((key) => params.has(key))
  // En un examen finalizado quien no ingresó está ausente; antes, pendiente.
  const hidden = data.estado === 'FINALIZADO' ? 'pendientes' : 'ausentes'

  function updateFilter(key: typeof ATTENDANCE_FILTER_KEYS[number] | 'page', value: string) {
    setParams((current) => {
      const next = new URLSearchParams(current)
      if (value) next.set(key, value)
      else next.delete(key)
      if (key !== 'page') next.delete('page')
      return next
    }, { replace: key === 'q' })
  }

  function clearFilters() {
    setParams((current) => {
      const next = new URLSearchParams(current)
      clearAttendanceFilters(next)
      return next
    })
  }

  return (
    <>
      <dl aria-label="Estadísticas de ingreso" className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-7">
        {Object.entries(STATISTICS).filter(([key]) => key !== hidden).map(([key, label]) => (
          <div key={key} className="rounded-lg border bg-card px-3 py-2">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="sciem-h3 sciem-tnum">{estadisticas[key as keyof typeof estadisticas]}</dd>
          </div>
        ))}
      </dl>

      <Card>
        <CardContent className="min-w-0 space-y-4">
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div className="min-w-0 space-y-2 sm:col-span-full">
              <Label htmlFor="attendance-search">Buscar por nombres, apellidos o código SIS</Label>
              <Input id="attendance-search" type="search" value={params.get('q') ?? ''}
                maxLength={ATTENDANCE_SEARCH_MAX_LENGTH} onChange={(event) => updateFilter('q', event.target.value)} />
            </div>
            <AttendanceFilterSelect filter="carrera" label="Carrera" allLabel="Todas las carreras"
              value={params.get('carrera')} onChange={updateFilter}
              options={filtros.carreras.map(({ id_carrera, nombre }) => ({ value: String(id_carrera), label: nombre }))} />
            <AttendanceFilterSelect filter="ambiente" label="Ambiente" allLabel="Todos los ambientes"
              value={params.get('ambiente')} onChange={updateFilter}
              options={filtros.ambientes.map(({ id_ambiente, nro_aula }) => ({
                value: id_ambiente === null ? ATTENDANCE_UNASSIGNED_ROOM : String(id_ambiente), label: nro_aula,
              }))} />
            <AttendanceFilterSelect filter="habilitacion" label="Habilitación" allLabel="Todas las habilitaciones"
              value={params.get('habilitacion')} onChange={updateFilter}
              options={filtros.habilitaciones.map((value) => ({ value, label: ELIGIBILITY[value].label }))} />
            <AttendanceFilterSelect filter="estado_ingreso" label="Estado de ingreso" allLabel="Todos los estados"
              value={params.get('estado_ingreso')} onChange={updateFilter}
              options={filtros.estados_ingreso.map((value) => ({ value, label: ENTRY_STATUS[value].label }))} />
            <AttendanceFilterSelect filter="tipo_estudiante" label="Tipo de estudiante" allLabel="Todos los estudiantes"
              value={params.get('tipo_estudiante')} onChange={updateFilter}
              options={ATTENDANCE_STUDENT_TYPES.map((value) => ({ value, label: STUDENT_TYPE_LABELS[value] }))} />
          </div>
          <div className="flex flex-wrap gap-2" role="group" aria-label="Filtros rápidos">
            {QUICK_FILTERS.map(({ filter, value, label, total }) => {
              const active = params.get(filter) === value
              return (
                <Button key={filter} type="button" size="sm" variant={active ? 'default' : 'outline'} aria-pressed={active}
                  onClick={() => updateFilter(filter, active ? '' : value)}>
                  {label} ({estadisticas[total]})
                </Button>
              )
            })}
            {hasFilters && <Button type="button" size="sm" variant="ghost" onClick={clearFilters}>Limpiar filtros</Button>}
          </div>

          {isUpdating ? (
            <LoadingState rows={3} label="Cargando resultados" />
          ) : data.estudiantes.length > 0 ? (
            data.lista_por_grupo ? <AttendanceByGroup detail={data} /> : <AttendanceList students={data.estudiantes} />
          ) : meta.total === 0 && hasFilters ? (
            <EmptyState icon={SearchX} title="No hay estudiantes que coincidan"
              description="0 coincidencias. Cambie la búsqueda o limpie los filtros para ver más estudiantes." />
          ) : (
            <EmptyState icon={Users} title="No hay estudiantes para mostrar"
              description="No hay estudiantes dentro de lo que puede consultar en este examen." />
          )}
        </CardContent>
        {!isUpdating && (
          <DataPagination page={meta.current_page} perPage={meta.per_page} total={meta.total}
            totalPages={meta.last_page} itemLabel="estudiantes"
            onPageChange={(page) => updateFilter('page', page === 1 ? '' : String(page))} />
        )}
      </Card>
    </>
  )
}

function AttendanceList({ students, label }: { students: ExamAttendanceStudent[]; label?: string }) {
  return (
    <>
      <AttendanceCardList students={students} label={label} />
      <AttendanceTable students={students} label={label} />
    </>
  )
}

/** «Lista por grupo» (HU-027): las filas llegan ordenadas por grupo; un grupo puede seguir en la página siguiente. */
function AttendanceByGroup({ detail }: { detail: ExamAttendanceDetailResponse['data'] }) {
  return detail.grupos.map((group) => {
    const students = detail.estudiantes.filter((student) => student.grupo.id_grupo === group.id_grupo)
    if (students.length === 0) return null
    const title = `Grupo ${group.num_grupo}`

    return (
      <section key={group.id_grupo} aria-label={title} className="space-y-2">
        <h2 className="sciem-h3">{title}</h2>
        <p className="text-sm text-muted-foreground">Docente: {group.docente ?? 'Sin docente asignado'}</p>
        <AttendanceList students={students} label={`del grupo ${group.num_grupo}`} />
      </section>
    )
  })
}

function AttendanceTable({ students, label }: { students: ExamAttendanceStudent[]; label?: string }) {
  return (
    <div role="region" aria-label={label ? `Nómina ${label}` : 'Nómina de seguimiento'} tabIndex={0}
      className="hidden overflow-x-auto rounded-md md:block [&_[data-slot=table-container]]:overflow-visible">
      <Table aria-label={label ? `Estudiantes ${label}` : 'Estudiantes del examen'}>
        <TableHeader>
          <TableRow>
            {HEADERS.map((label) => <TableHead scope="col" key={label}>{label}</TableHead>)}
          </TableRow>
        </TableHeader>
        <TableBody>
          {students.map((student) => (
            <TableRow key={student.id_estudiante}>
              <TableCell className="sciem-tnum">{student.cod_sis}</TableCell>
              <TableCell className="min-w-36 whitespace-normal wrap-anywhere font-medium">
                {student.nombre_completo}
                {student.es_excepcional && <ExceptionalMark />}
              </TableCell>
              <TableCell className="min-w-28 whitespace-normal wrap-anywhere">{student.carrera?.nombre ?? '—'}</TableCell>
              <TableCell>{student.grupo.num_grupo}</TableCell>
              <TableCell>
                {student.ambiente ?? 'Sin ambiente asignado'}
                {student.origen_ambiente && (
                  <p className="text-xs text-muted-foreground">{ROOM_ORIGIN[student.origen_ambiente]}</p>
                )}
              </TableCell>
              <TableCell>
                <Badge variant="outline" className={ELIGIBILITY[student.estado_habilitacion].tone}>
                  {ELIGIBILITY[student.estado_habilitacion].label}
                </Badge>
              </TableCell>
              <TableCell>
                <div className="flex flex-col gap-1">
                  <Badge variant="outline" className={ENTRY_STATUS[student.estado_ingreso].tone}>
                    {ENTRY_STATUS[student.estado_ingreso].label}
                  </Badge>
                  {student.expulsado_en && <Badge variant="outline">Expulsado</Badge>}
                </div>
              </TableCell>
              <TableCell className="sciem-tnum">{student.hora_ingreso ?? '—'}</TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  )
}
