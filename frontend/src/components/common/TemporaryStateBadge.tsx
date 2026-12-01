import { Badge } from '@/components/ui/badge'
import {
  TEMPORARY_ACCOUNT_STATE_CLASS,
  TEMPORARY_ACCOUNT_STATE_LABEL,
  type TemporaryAccountState,
} from '@/lib/temporaryAccount'

interface TemporaryStateBadgeProps {
  state: TemporaryAccountState
}

/** Estado de una cuenta de auxiliar temporal: Activo, Vencido o Desactivado. */
export function TemporaryStateBadge({ state }: TemporaryStateBadgeProps) {
  return <Badge className={TEMPORARY_ACCOUNT_STATE_CLASS[state]}>{TEMPORARY_ACCOUNT_STATE_LABEL[state]}</Badge>
}
