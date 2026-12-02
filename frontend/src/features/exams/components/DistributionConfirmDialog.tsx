import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import type { DistributionConfirmation } from '../types/roomDistribution.types'
import { DISTRIBUTION_CONFIRMATIONS } from '../utils/roomDistributionMessages'

interface Props { kind: DistributionConfirmation | null; busy: boolean; onCancel: () => void; onConfirm: () => void }

export function DistributionConfirmDialog({ kind, busy, onCancel, onConfirm }: Props) {
  const content = DISTRIBUTION_CONFIRMATIONS[kind ?? 'leave']

  return (
    <ConfirmDialog
      open={kind !== null}
      onOpenChange={(open) => { if (!open) onCancel() }}
      title={content.title}
      description={content.description}
      confirmLabel={content.confirm}
      cancelLabel={'cancel' in content ? content.cancel : 'Seguir editando'}
      pending={busy}
      onConfirm={onConfirm}
    />
  )
}
