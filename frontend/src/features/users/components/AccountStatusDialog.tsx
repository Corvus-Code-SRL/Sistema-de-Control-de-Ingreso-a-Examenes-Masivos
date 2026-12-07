import { UserCheck, UserX } from 'lucide-react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import { statusChangeTexts } from '../lib/accountStatus'
import { accountFullName, type UserAccount } from '../types/users.types'

interface AccountStatusDialogProps {
  account: UserAccount | null
  busy: boolean
  error: string | null
  onCancel: () => void
  onConfirm: () => void
}

/** Confirmación de habilitar o deshabilitar una cuenta; deshabilitar es la acción destructiva (tono de peligro). */
export function AccountStatusDialog({ account, busy, error, onCancel, onConfirm }: AccountStatusDialogProps) {
  if (account === null) return null

  const disabling = account.estado === 'ACTIVO'
  const texts = statusChangeTexts(account, accountFullName(account))

  return (
    <ConfirmDialog
      open
      onOpenChange={(open) => !open && onCancel()}
      title={texts.title}
      description={texts.description}
      confirmLabel={texts.confirmLabel}
      pendingLabel={texts.pendingLabel}
      tone={disabling ? 'danger' : 'default'}
      icon={disabling ? UserX : UserCheck}
      iconTone={disabling ? 'danger' : 'brand'}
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
