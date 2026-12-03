import { AlertCircle } from 'lucide-react'
import { SearchInput } from '@/components/common/SearchInput'
import { DatePicker } from '@/components/common/DatePicker'
import { FormSelect } from '@/components/common/FormSelect'
import { Label } from '@/components/ui/label'
import type { AuditLogOptions } from '../types/auditLog.types'
import { MAX_SEARCH_LENGTH } from '../utils/filters'

const ALL = 'todos'

interface AuditLogFiltersProps {
  searchInput: string
  onSearchChange: (value: string) => void
  accion: string | null
  modulo: string | null
  desde: string | null
  hasta: string | null
  options: AuditLogOptions
  /** Los catálogos no cargaron: los selectores se deshabilitan, el listado sigue funcionando. */
  optionsUnavailable: boolean
  onActionChange: (accion: string | null) => void
  onModuleChange: (modulo: string | null) => void
  onSinceChange: (desde: string | null) => void
  onUntilChange: (hasta: string | null) => void
  /** Mensaje cuando «Desde» es posterior a «Hasta»; null si el rango es válido. */
  rangeError: string | null
  /** Cambia al limpiar los filtros, para descartar fechas escritas a medias. */
  resetKey?: number
}

/** Usuario, acción, módulo y rango de fechas (día de La Paz) del listado. */
export function AuditLogFilters({
  searchInput,
  onSearchChange,
  accion,
  modulo,
  desde,
  hasta,
  options,
  optionsUnavailable,
  onActionChange,
  onModuleChange,
  onSinceChange,
  onUntilChange,
  rangeError,
  resetKey,
}: AuditLogFiltersProps) {
  return (
    <div className="space-y-3">
      {/*
        items-end: las fechas llevan etiqueta visible y el resto no; así todos los campos comparten la línea de abajo.
        Desde y Hasta van siempre juntas; en dos columnas el buscador ocupa la fila entera.
      */}
      <div className="grid grid-cols-2 items-end gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(9.5rem,0.8fr)_minmax(9.5rem,0.8fr)]">
        <SearchInput
          className="col-span-2 xl:col-span-1"
          type="search"
          value={searchInput}
          maxLength={MAX_SEARCH_LENGTH}
          onChange={(event) => onSearchChange(event.target.value)}
          placeholder="Buscar por nombre o código SIS"
          aria-label="Buscar usuario por nombre o código SIS"
        />

        <div className="col-span-2 sm:col-span-1">
          <Label htmlFor="audit-log-action" className="sr-only">
            Acción
          </Label>
          <FormSelect
            id="audit-log-action"
            ariaLabel="Acción"
            value={accion ?? ALL}
            placeholder={optionsUnavailable ? 'Acciones no disponibles' : 'Todas las acciones'}
            disabled={optionsUnavailable}
            options={[
              { value: ALL, label: 'Todas las acciones' },
              ...options.acciones.map((action) => ({ value: action.codigo, label: action.etiqueta })),
            ]}
            onValueChange={(value) => onActionChange(value === ALL ? null : value)}
          />
        </div>

        <div className="col-span-2 sm:col-span-1">
          <Label htmlFor="audit-log-module" className="sr-only">
            Módulo
          </Label>
          <FormSelect
            id="audit-log-module"
            ariaLabel="Módulo"
            value={modulo ?? ALL}
            placeholder={optionsUnavailable ? 'Módulos no disponibles' : 'Todos los módulos'}
            disabled={optionsUnavailable}
            options={[
              { value: ALL, label: 'Todos los módulos' },
              ...options.modulos.map((module) => ({ value: module.clave, label: module.etiqueta })),
            ]}
            onValueChange={(value) => onModuleChange(value === ALL ? null : value)}
          />
        </div>

        <div className="min-w-0 space-y-1">
          <Label htmlFor="audit-log-since" className="text-xs text-muted-foreground">
            Desde
          </Label>
          <DatePicker
            id="audit-log-since"
            value={desde ?? ''}
            resetKey={resetKey}
            aria-invalid={rangeError !== null || undefined}
            aria-describedby={rangeError ? 'audit-log-range-error' : undefined}
            onChange={(value) => onSinceChange(value || null)}
          />
        </div>

        <div className="min-w-0 space-y-1">
          <Label htmlFor="audit-log-until" className="text-xs text-muted-foreground">
            Hasta
          </Label>
          <DatePicker
            id="audit-log-until"
            value={hasta ?? ''}
            resetKey={resetKey}
            aria-invalid={rangeError !== null || undefined}
            aria-describedby={rangeError ? 'audit-log-range-error' : undefined}
            onChange={(value) => onUntilChange(value || null)}
          />
        </div>
      </div>

      {rangeError && (
        <p id="audit-log-range-error" role="alert" className="flex items-start gap-1.5 text-sm text-danger-fg">
          <AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
          {rangeError}
        </p>
      )}
    </div>
  )
}
