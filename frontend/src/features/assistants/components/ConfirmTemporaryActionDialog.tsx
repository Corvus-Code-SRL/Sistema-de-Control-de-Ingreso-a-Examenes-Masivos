import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import {
  CANCEL_LABEL,
  DEACTIVATE_CONFIRM_LABEL,
  DEACTIVATE_LABEL,
  REGENERATE_CONFIRM_LABEL,
  REGENERATE_LABEL,
} from '../lib/temporaryAssistantTexts'
import type { PendingAction } from '../hooks/useTemporaryAssistantAction'

interface ConfirmTemporaryActionDialogProps {
  pending: PendingAction | null
  busy: boolean
  error: string | null
  onConfirm: () => void
  onCancel: () => void
}

/** Confirmación de «Desactivar» o «Regenerar contraseña»: ninguna de las dos se deshace. */
export function ConfirmTemporaryActionDialog({
  pending,
  busy,
  error,
  onConfirm,
  onCancel,
}: ConfirmTemporaryActionDialogProps) {
  const isDeactivate = pending?.kind === 'deactivate'
  const name = pending?.assistant.nombre_completo ?? ''

  return (
    <ConfirmDialog
      open={pending !== null}
      onOpenChange={(open) => !open && onCancel()}
      title={isDeactivate ? `${DEACTIVATE_LABEL} auxiliar temporal` : REGENERATE_LABEL}
      description={
        isDeactivate
          ? `¿Desea desactivar a ${name}? Perderá el acceso de inmediato y la cuenta no se puede volver a activar.`
          : `¿Desea generar una contraseña nueva para ${name}? ` +
            'La anterior dejará de funcionar y su sesión se cerrará.'
      }
      cancelLabel={CANCEL_LABEL}
      confirmLabel={isDeactivate ? DEACTIVATE_CONFIRM_LABEL : REGENERATE_CONFIRM_LABEL}
      confirmVariant={isDeactivate ? 'destructive' : 'default'}
      pending={busy}
      onConfirm={onConfirm}
    >
      {error && (
        <p role="alert" className="text-sm font-medium text-danger">
          {error}
        </p>
      )}
    </ConfirmDialog>
  )
}
