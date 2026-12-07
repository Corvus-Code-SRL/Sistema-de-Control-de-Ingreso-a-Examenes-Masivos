import { useState } from 'react'
import { X, XCircle } from 'lucide-react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import { firstName } from '../lib/invitationFormat'
import type { InvitationDetail } from '../types/invitation.types'
import { isConflict, responseErrorMessage } from './responseError'

interface RejectInvitationDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  invitation: InvitationDetail
  onConfirm: () => Promise<void>
  onConflict: (message: string) => void
}

/** Rechazar (CA-8). El examen no cambia. No se pide motivo: la invitación no lo guarda. */
export function RejectInvitationDialog({
  open,
  onOpenChange,
  invitation,
  onConfirm,
  onConflict,
}: RejectInvitationDialogProps) {
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  async function handleConfirm() {
    setError(null)
    setSubmitting(true)

    try {
      await onConfirm()
    } catch (cause) {
      const message = responseErrorMessage(cause, 'id_invitacion', 'No se pudo rechazar la invitación. Intente de nuevo.')

      if (isConflict(cause)) {
        onConflict(message)
      } else {
        setError(message)
      }
    } finally {
      setSubmitting(false)
    }
  }

  function handleOpenChange(next: boolean) {
    if (!next) setError(null)
    onOpenChange(next)
  }

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={handleOpenChange}
      contentClassName="md:max-w-lg"
      icon={XCircle}
      iconTone="danger"
      title="¿Rechazar la invitación?"
      cancelLabel="Volver"
      confirmLabel="Rechazar invitación"
      pendingLabel="Rechazando…"
      tone="danger"
      confirmIcon={X}
      pending={submitting}
      onConfirm={() => void handleConfirm()}
    >
      <p className="text-sm text-muted-foreground">
        {firstName(invitation.invitante.nombre_completo)} verá «Rechazada» y el examen no cambia.
      </p>
      {error && (
        <p role="alert" className="text-sm font-medium text-danger-fg">
          {error}
        </p>
      )}
    </ConfirmDialog>
  )
}
