import { Ban, CheckCircle2, Clock, XCircle, type LucideIcon } from 'lucide-react'
import { INVITATION_STATE_LABELS } from '../lib/collaboratorFormat'
import type { CollaboratorInvitationState } from '../types/collaborator.types'
import { Badge, type BadgeVariant } from '@/components/ui/badge'

const STATE_STYLES: Record<CollaboratorInvitationState, { icon: LucideIcon; variant: BadgeVariant }> = {
  PENDIENTE: { icon: Clock, variant: 'warning' },
  ACEPTADA: { icon: CheckCircle2, variant: 'success' },
  RECHAZADA: { icon: XCircle, variant: 'destructive' },
  SIN_EFECTO: { icon: Ban, variant: 'neutral' },
}

interface CollaboratorInvitationStateBadgeProps {
  state: CollaboratorInvitationState
}

/** Estado de una invitación enviada: siempre con icono y texto, el color nunca es lo único que lo distingue. */
export function CollaboratorInvitationStateBadge({ state }: CollaboratorInvitationStateBadgeProps) {
  const { icon: Icon, variant } = STATE_STYLES[state]

  return (
    <Badge variant={variant}>
      <Icon aria-hidden="true" />
      {INVITATION_STATE_LABELS[state]}
    </Badge>
  )
}
