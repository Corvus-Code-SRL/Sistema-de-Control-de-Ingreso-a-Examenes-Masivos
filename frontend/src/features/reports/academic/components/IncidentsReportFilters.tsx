import { DatePicker } from '@/components/common/DatePicker'
import { FormSelect } from '@/components/common/FormSelect'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import type {
  Career,
  Faculty,
  FaultType,
  IncidentState,
  IncidentTypeFilter,
} from '../types/incidentsReport.types'

const ALL = 'todos'

export const STATE_OPTIONS: Array<{ value: IncidentState; label: string }> = [
  { value: 'APROBADO', label: 'Aprobada' },
  { value: 'PENDIENTE', label: 'Pendiente' },
  { value: 'RECHAZADO', label: 'Rechazada' },
  { value: 'NO_REPORTADO', label: 'No reportado' },
]

export const ALIEN_TYPE_LABEL = 'Intento de ingreso a examen ajeno'

interface IncidentsReportFiltersProps {
  desde: string
  hasta: string
  faculty: number | null
  career: number | null
  type: IncidentTypeFilter | null
  state: IncidentState | null
  faculties: Faculty[]
  careers: Career[]
  types: FaultType[]
  facultiesUnavailable: boolean
  careersUnavailable: boolean
  typesUnavailable: boolean
  rangeError: string | null
  generating: boolean
  onDesdeChange: (value: string) => void
  onHastaChange: (value: string) => void
  onFacultyChange: (value: number | null) => void
  onCareerChange: (value: number | null) => void
  onTypeChange: (value: IncidentTypeFilter | null) => void
  onStateChange: (value: IncidentState | null) => void
  onGenerate: () => void
}

/**
 * Filtros del reporte. El rango se aplica con «Generar»; los combos, al elegir. La carrera se habilita al elegir
 * una facultad y solo ofrece las carreras de esa facultad.
 */
export function IncidentsReportFilters(props: IncidentsReportFiltersProps) {
  const facultyCareers = props.careers.filter((career) => career.id_facultad === props.faculty)

  return (
    <div className="space-y-3">
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="desde">Desde</Label>
          <DatePicker
            id="desde"
            value={props.desde}
            max={props.hasta}
            onChange={props.onDesdeChange}
            aria-invalid={props.rangeError !== null}
            className="w-full"
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="hasta">Hasta</Label>
          <DatePicker
            id="hasta"
            value={props.hasta}
            min={props.desde}
            onChange={props.onHastaChange}
            aria-invalid={props.rangeError !== null}
            className="w-full"
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="facultad">Facultad</Label>
          <FormSelect
            id="facultad"
            ariaLabel="Facultad"
            value={props.faculty === null ? ALL : String(props.faculty)}
            placeholder={props.facultiesUnavailable ? 'Facultades no disponibles' : 'Todas'}
            disabled={props.facultiesUnavailable}
            options={[
              { value: ALL, label: 'Todas' },
              ...props.faculties.map((faculty) => ({ value: String(faculty.id_facultad), label: faculty.nombre })),
            ]}
            onValueChange={(value) => props.onFacultyChange(value === ALL ? null : Number(value))}
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="carrera">Carrera</Label>
          <FormSelect
            id="carrera"
            ariaLabel="Carrera"
            value={props.career === null ? ALL : String(props.career)}
            placeholder={props.faculty === null ? 'Elija una facultad' : 'Todas'}
            disabled={props.faculty === null || props.careersUnavailable}
            options={[
              { value: ALL, label: 'Todas' },
              ...facultyCareers.map((career) => ({ value: String(career.id_carrera), label: career.nombre })),
            ]}
            onValueChange={(value) => props.onCareerChange(value === ALL ? null : Number(value))}
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="tipo">Tipo de incidencia</Label>
          <FormSelect
            id="tipo"
            ariaLabel="Tipo de incidencia"
            value={props.type === null ? ALL : String(props.type)}
            placeholder={props.typesUnavailable ? 'Tipos no disponibles' : 'Todos'}
            disabled={props.typesUnavailable}
            options={[
              { value: ALL, label: 'Todos' },
              ...props.types.map((type) => ({ value: String(type.id_falta), label: type.nombre })),
              { value: 'AJENO', label: ALIEN_TYPE_LABEL },
            ]}
            onValueChange={(value) =>
              props.onTypeChange(value === ALL ? null : value === 'AJENO' ? 'AJENO' : Number(value))
            }
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="estado">Estado</Label>
          <FormSelect
            id="estado"
            ariaLabel="Estado"
            value={props.state ?? ALL}
            placeholder="Todos"
            options={[{ value: ALL, label: 'Todos' }, ...STATE_OPTIONS]}
            onValueChange={(value) =>
              props.onStateChange(STATE_OPTIONS.find((option) => option.value === value)?.value ?? null)
            }
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <span aria-hidden="true" className="text-sm font-medium text-transparent select-none">
            Generar
          </span>
          <Button onClick={props.onGenerate} disabled={props.rangeError !== null || props.generating}>
            Generar
          </Button>
        </div>
      </div>

      {props.rangeError && (
        <p role="alert" className="text-sm font-medium text-danger-fg">
          {props.rangeError}
        </p>
      )}
    </div>
  )
}
