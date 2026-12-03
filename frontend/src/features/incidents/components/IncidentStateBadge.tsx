import { CheckCircle2, Clock, XCircle } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import type { IncidentState } from '../types/incident.types'

interface IncidentStateBadgeProps {
  estado: IncidentState
}

export function IncidentStateBadge({ estado }: IncidentStateBadgeProps) {
  if (estado === 'PENDIENTE') {
    return (
      <Badge variant="warning">
        <Clock className="size-3" aria-hidden="true" />
        Pendiente
      </Badge>
    )
  }

  if (estado === 'APROBADO') {
    return (
      <Badge variant="success">
        <CheckCircle2 className="size-3" aria-hidden="true" />
        Aprobado
      </Badge>
    )
  }

  return (
    <Badge variant="neutral">
      <XCircle className="size-3" aria-hidden="true" />
      Rechazado
    </Badge>
  )
}
