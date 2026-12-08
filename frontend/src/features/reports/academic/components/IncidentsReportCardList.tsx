import type { IncidentRecord } from '../types/incidentsReport.types'
import { IncidentStateBadge } from './IncidentStateBadge'

/** Incidencias en móvil: una tarjeta por incidencia con los mismos datos que la tabla. */
export function IncidentsReportCardList({ records }: { records: IncidentRecord[] }) {
  return (
    <ul aria-label="Incidencias del reporte" className="md:hidden">
      {records.map((record) => (
        <li
          key={`${record.origen}-${record.id}`}
          className="space-y-1 border-b border-border px-4 py-3 last:border-b-0"
        >
          <div className="flex items-start justify-between gap-2">
            <p className="text-sm font-medium text-foreground">{record.estudiante}</p>
            <IncidentStateBadge state={record.estado} label={record.estado_etiqueta} />
          </div>
          <p className="sciem-tnum text-xs text-muted-foreground">
            {record.cod_sis} · {record.fecha}
          </p>
          <p className="text-xs text-foreground">{record.tipo}</p>
          <p className="text-xs text-muted-foreground">
            {record.examen} · {record.carrera ?? '—'}
          </p>
        </li>
      ))}
    </ul>
  )
}
