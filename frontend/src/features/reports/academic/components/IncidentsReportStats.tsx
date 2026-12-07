import { Card } from '@/components/ui/card'
import { cn } from '@/lib/utils'
import type { IncidentsReportStats as IncidentsReportStatsData } from '../types/incidentsReport.types'

interface IncidentsReportStatsProps {
  stats: IncidentsReportStatsData | null
}

/** Totales del rango: incidencias, estudiantes, aprobadas (ya en la Central de Riesgo), pendientes y no reportadas. */
export function IncidentsReportStats({ stats }: IncidentsReportStatsProps) {
  const values = stats ?? { total: 0, estudiantes: 0, aprobadas: 0, pendientes: 0, noReportadas: 0 }
  const cards = [
    { id: 'total', label: 'Incidencias en el rango', value: values.total, danger: false },
    { id: 'estudiantes', label: 'Estudiantes', value: values.estudiantes, danger: false },
    { id: 'aprobadas', label: 'Aprobadas (Central de Riesgo)', value: values.aprobadas, danger: values.aprobadas > 0 },
    { id: 'pendientes', label: 'Pendientes de revisión', value: values.pendientes, danger: false },
    { id: 'no-reportadas', label: 'Intentos ajenos no reportados', value: values.noReportadas, danger: false },
  ]

  return (
    <div className="grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
      {cards.map((card) => (
        <Card key={card.id} className="p-4" data-testid={`stat-${card.id}`}>
          <p className="text-xs font-medium text-muted-foreground">{card.label}</p>
          <p className={cn('sciem-tnum mt-1 text-2xl font-bold', card.danger && 'text-danger')}>{card.value}</p>
        </Card>
      ))}
    </div>
  )
}
