import { RotateCcw } from 'lucide-react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import type { UnassignableSubject } from '../types/unassignSubject.types'

interface ReactivateSubjectDialogProps {
  subject: UnassignableSubject | null
  careerName: string
  periodLabel: string
  submitting: boolean
  error: string | null
  onCancel: () => void
  onConfirm: () => void
}

/** Confirmación sencilla antes de reactivar. Cancelar cierra sin pedir nada al servidor. */
export function ReactivateSubjectDialog({
  subject,
  careerName,
  periodLabel,
  submitting,
  error,
  onCancel,
  onConfirm,
}: ReactivateSubjectDialogProps) {
  return (
    <ConfirmDialog
      open={subject !== null}
      onOpenChange={(open) => !open && onCancel()}
      contentClassName="md:max-w-lg"
      icon={RotateCcw}
      iconTone="brand"
      title={subject ? `¿Reactivar ${subject.nombre}?` : ''}
      description={subject ? `${subject.codigo} · ${careerName} · período ${periodLabel}` : undefined}
      confirmLabel="Reactivar"
      pendingLabel="Reactivando…"
      pending={submitting}
      onConfirm={onConfirm}
    >
      <ul className="list-disc space-y-1.5 pl-5 text-sm text-muted-foreground">
        <li>Volverá a aparecer al registrar grupos de esta carrera en {periodLabel}.</li>
      </ul>
      {error && (
        <p role="alert" className="text-sm font-medium text-danger-fg">
          {error}
        </p>
      )}
    </ConfirmDialog>
  )
}
