import { KeyRound } from 'lucide-react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import {
  RESET_PASSWORD_DESCRIPTION,
  RESET_PASSWORD_LABEL,
  RESET_PASSWORD_PENDING_LABEL,
  resetPasswordTitle,
} from '../lib/passwordReset'
import { accountFullName, type UserAccount } from '../types/users.types'

interface PasswordResetDialogProps {
  account: UserAccount | null
  busy: boolean
  error: string | null
  onCancel: () => void
  onConfirm: () => void
}

/** Confirmación de restablecer la contraseña de una cuenta: la actual deja de servir al confirmar. */
export function PasswordResetDialog({ account, busy, error, onCancel, onConfirm }: PasswordResetDialogProps) {
  if (account === null) return null

  return (
    <ConfirmDialog
      open
      onOpenChange={(open) => !open && onCancel()}
      title={resetPasswordTitle(accountFullName(account))}
      description={RESET_PASSWORD_DESCRIPTION}
      confirmLabel={RESET_PASSWORD_LABEL}
      pendingLabel={RESET_PASSWORD_PENDING_LABEL}
      icon={KeyRound}
      iconTone="brand"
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
