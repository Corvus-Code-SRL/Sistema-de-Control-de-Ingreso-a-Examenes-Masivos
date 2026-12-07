import { Badge, type BadgeVariant } from '@/components/ui/badge'
import type { IncidentState } from '../types/incidentsReport.types'

/** Mismos colores que el PDF: aprobada en rojo (va a la Central de Riesgo), pendiente en ámbar y el resto en gris. */
const STATE_VARIANTS: Record<IncidentState, BadgeVariant> = {
  APROBADO: 'destructive',
  PENDIENTE: 'warning',
  RECHAZADO: 'neutral',
  NO_REPORTADO: 'neutral',
}

export function IncidentStateBadge({ state, label }: { state: IncidentState; label: string }) {
  return <Badge variant={STATE_VARIANTS[state]}>{label}</Badge>
}
