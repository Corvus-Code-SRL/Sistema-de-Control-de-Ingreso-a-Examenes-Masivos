import { CheckCircle2, CircleX, Clock } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { Badge, type BadgeVariant } from '@/components/ui/badge'
import type { LateEntryRequestStatus } from '../types/late-entry.types'
import { LATE_ENTRY_STATUS_LABELS } from './lateEntryMessages'

const STATUS_STYLES: Record<LateEntryRequestStatus, { icon: LucideIcon; variant: BadgeVariant }> = {
  PENDIENTE: { icon: Clock, variant: 'warning' },
  AUTORIZADA: { icon: CheckCircle2, variant: 'success' },
  RECHAZADA: { icon: CircleX, variant: 'destructive' },
}

interface LateEntryRequestStatusBadgeProps {
  status: LateEntryRequestStatus
  /** Texto propio del flujo, como «Esperando al docente»; por defecto, el nombre del estado. */
  label?: string
}

/** Estado de una solicitud de ingreso con retraso: siempre con icono y texto. */
export function LateEntryRequestStatusBadge({ status, label }: LateEntryRequestStatusBadgeProps) {
  const { icon: Icon, variant } = STATUS_STYLES[status]

  return (
    <Badge variant={variant}>
      <Icon aria-hidden="true" />
      {label ?? LATE_ENTRY_STATUS_LABELS[status]}
    </Badge>
  )
}
