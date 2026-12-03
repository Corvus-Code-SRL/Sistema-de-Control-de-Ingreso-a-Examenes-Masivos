import { CheckCircle2, Clock, XCircle } from 'lucide-react'
import { Badge, type BadgeVariant } from '@/components/ui/badge'
import { STATE_LABEL } from '../lib/invitationFormat'
import type { InvitationState } from '../types/invitation.types'

const VARIANT: Record<InvitationState, BadgeVariant> = {
  PENDIENTE: 'warning',
  ACEPTADA: 'success',
  RECHAZADA: 'neutral',
  SIN_EFECTO: 'neutral',
}

const ICON = {
  PENDIENTE: Clock,
  ACEPTADA: CheckCircle2,
  RECHAZADA: XCircle,
  SIN_EFECTO: Clock,
} as const

/** Estado con icono y texto, nunca solo color. */
export function InvitationStateBadge({ estado, suffix }: { estado: InvitationState; suffix?: string }) {
  const Icon = ICON[estado]

  return (
    <Badge variant={VARIANT[estado]}>
      <Icon aria-hidden="true" />
      {STATE_LABEL[estado]}
      {suffix ? ` ${suffix}` : ''}
    </Badge>
  )
}
