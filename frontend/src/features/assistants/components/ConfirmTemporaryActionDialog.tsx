import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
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
    <Dialog open={pending !== null} onOpenChange={(open) => !open && onCancel()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{isDeactivate ? `${DEACTIVATE_LABEL} auxiliar temporal` : REGENERATE_LABEL}</DialogTitle>
          <DialogDescription>
            {isDeactivate
              ? `¿Desea desactivar a ${name}? Perderá el acceso de inmediato y la cuenta no se puede volver a activar.`
              : `¿Desea generar una contraseña nueva para ${name}? ` +
                'La anterior dejará de funcionar y su sesión se cerrará.'}
          </DialogDescription>
        </DialogHeader>

        {error && (
          <p role="alert" className="text-sm font-medium text-danger">
            {error}
          </p>
        )}

        <DialogFooter>
          <Button type="button" variant="outline" disabled={busy} onClick={onCancel}>
            {CANCEL_LABEL}
          </Button>
          <Button
            type="button"
            variant={isDeactivate ? 'destructive' : 'default'}
            disabled={busy}
            onClick={onConfirm}
          >
            {isDeactivate ? DEACTIVATE_CONFIRM_LABEL : REGENERATE_CONFIRM_LABEL}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
