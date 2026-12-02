import { AlertCircle } from 'lucide-react'
import { SearchInput } from '@/components/common/SearchInput'
import { DatePicker } from '@/components/common/DatePicker'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { FormSelect } from '@/components/common/FormSelect'

import type { AuditLogOptions } from '@/features/audit-log'
import type { AuditLogReportExportFilters } from '../types/auditLogReport.types'

const ALL = 'todos'

interface AuditLogReportFiltersProps {
  draft: AuditLogReportExportFilters
  options: AuditLogOptions
  optionsUnavailable: boolean
  rangeError: string | null
  generating: boolean
  onChange: (draft: AuditLogReportExportFilters) => void
  onGenerate: () => void
  onClear: () => void
}

/** HU-068: filtros en borrador que el administrador aplica de forma explícita. */
export function AuditLogReportFilters({
  draft,
  options,
  optionsUnavailable,
  rangeError,
  generating,
  onChange,
  onGenerate,
  onClear,
}: AuditLogReportFiltersProps) {
  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(event) => {
        event.preventDefault()

        if (!rangeError && !generating) {
          onGenerate()
        }
      }}
    >
      {/* Desde y Hasta van siempre juntas; desde lg, Usuario las acompaña y Acción y Módulo comparten la segunda fila. */}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="audit-report-desde">
            Desde *
          </Label>

          <DatePicker
            id="audit-report-desde"
            required
            value={draft.desde}
            max={draft.hasta || undefined}
            aria-invalid={rangeError !== null}
            aria-describedby={
              rangeError ? 'audit-report-range-error' : undefined
            }
            onChange={(value) =>
              onChange({
                ...draft,
                desde: value,
              })
            }
            className="w-full"
          />
        </div>

        <div className="flex min-w-0 flex-col gap-1.5">
          <Label htmlFor="audit-report-hasta">
            Hasta *
          </Label>

          <DatePicker
            id="audit-report-hasta"
            required
            value={draft.hasta}
            min={draft.desde || undefined}
            aria-invalid={rangeError !== null}
            aria-describedby={
              rangeError ? 'audit-report-range-error' : undefined
            }
            onChange={(value) =>
              onChange({
                ...draft,
                hasta: value,
              })
            }
            className="w-full"
          />
        </div>

        <div className="col-span-2 flex flex-col gap-1.5">
          <Label htmlFor="audit-report-user">
            Usuario
          </Label>

          <SearchInput
            id="audit-report-user"
            type="search"
            value={draft.q}
            maxLength={100}
            placeholder="Buscar por nombre o código SIS"
            onChange={(event) =>
              onChange({
                ...draft,
                q: event.target.value,
              })
            }
          />
        </div>

        <div className="col-span-2 flex flex-col gap-1.5 sm:col-span-1 lg:col-span-2">
          <Label htmlFor="audit-report-action">
            Acción
          </Label>

          <FormSelect
            id="audit-report-action"
            ariaLabel="Acción"
            value={draft.accion ?? ALL}
            placeholder={
              optionsUnavailable
                ? 'Acciones no disponibles'
                : 'Todas las acciones'
            }
            disabled={optionsUnavailable}
            options={[
              {
                value: ALL,
                label: 'Todas las acciones',
              },
              ...options.acciones.map((action) => ({
                value: action.codigo,
                label: action.etiqueta,
              })),
            ]}
            onValueChange={(value) =>
              onChange({
                ...draft,
                accion: value === ALL ? null : value,
              })
            }
          />
        </div>

        <div className="col-span-2 flex flex-col gap-1.5 sm:col-span-1 lg:col-span-2">
          <Label htmlFor="audit-report-module">
            Módulo
          </Label>

          <FormSelect
            id="audit-report-module"
            ariaLabel="Módulo"
            value={draft.modulo ?? ALL}
            placeholder={
              optionsUnavailable
                ? 'Módulos no disponibles'
                : 'Todos los módulos'
            }
            disabled={optionsUnavailable}
            options={[
              {
                value: ALL,
                label: 'Todos los módulos',
              },
              ...options.modulos.map((module) => ({
                value: module.clave,
                label: module.etiqueta,
              })),
            ]}
            onValueChange={(value) =>
              onChange({
                ...draft,
                modulo: value === ALL ? null : value,
              })
            }
          />
        </div>
      </div>

      {rangeError && (
        <p
          id="audit-report-range-error"
          role="alert"
          className="flex items-start gap-1.5 text-sm text-danger-fg"
        >
          <AlertCircle
            className="mt-0.5 size-4 shrink-0"
            aria-hidden="true"
          />
          {rangeError}
        </p>
      )}

      {optionsUnavailable && (
        <p
          role="status"
          className="text-sm text-muted-foreground"
        >
          No se pudieron cargar las acciones y los módulos.
          Puede generar el reporte con los demás filtros.
        </p>
      )}

      <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
        <Button
          type="button"
          variant="outline"
          onClick={onClear}
          disabled={generating}
        >
          Limpiar filtros
        </Button>

        <Button
          type="submit"
          disabled={rangeError !== null || generating}
        >
          {generating ? 'Generando...' : 'Generar reporte'}
        </Button>
      </div>
    </form>
  )
}
