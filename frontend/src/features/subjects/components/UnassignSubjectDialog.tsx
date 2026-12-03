import { XCircle } from 'lucide-react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import type { UnassignableSubject } from '../types/unassignSubject.types'

interface UnassignSubjectDialogProps {
  subject: UnassignableSubject | null
  careerName: string
  periodLabel: string
  submitting: boolean
  error: string | null
  onCancel: () => void
  onConfirm: () => void
}

/** CA-3: confirmación antes de desvincular. Cancelar cierra sin pedir nada al servidor. */
export function UnassignSubjectDialog({
  subject,
  careerName,
  periodLabel,
  submitting,
  error,
  onCancel,
  onConfirm,
}: UnassignSubjectDialogProps) {
  return (
    <ConfirmDialog
      open={subject !== null}
      onOpenChange={(open) => !open && onCancel()}
      contentClassName="md:max-w-lg"
      icon={XCircle}
      iconTone="danger"
      title={subject ? `¿Desvincular ${subject.nombre}?` : ''}
      description={subject ? `${subject.codigo} · ${careerName} · período ${periodLabel}` : undefined}
      confirmLabel="Desvincular"
      pendingLabel="Desvinculando…"
      tone="danger"
      confirmIcon={XCircle}
      pending={submitting}
      onConfirm={onConfirm}
    >
      <ul className="list-disc space-y-1.5 pl-5 text-sm text-muted-foreground">
        <li>Ya no aparecerá al registrar grupos de esta carrera en {periodLabel}.</li>
        <li>No se borra: queda «Desvinculada» y el cambio va a la bitácora.</li>
        <li>Los períodos anteriores no cambian.</li>
      </ul>
      {error && (
        <p role="alert" className="text-sm font-medium text-danger-fg">
          {error}
        </p>
      )}
    </ConfirmDialog>
  )
}
