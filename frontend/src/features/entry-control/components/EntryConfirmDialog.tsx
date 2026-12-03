import type { ReactNode } from 'react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'

interface EntryConfirmDialogProps {
  open: boolean
  title: string
  description: ReactNode
  confirmLabel: string
  cancelLabel: string
  busy: boolean
  onConfirm: () => void
  onOpenChange: (open: boolean) => void
}

/** Confirmación de «registrar de todos modos» del control de ingreso y del ingreso con retraso. */
export function EntryConfirmDialog({
  open, title, description, confirmLabel, cancelLabel, busy, onConfirm, onOpenChange,
}: EntryConfirmDialogProps) {
  return (
    <ConfirmDialog
      open={open}
      onOpenChange={onOpenChange}
      title={title}
      description={description}
      confirmLabel={confirmLabel}
      cancelLabel={cancelLabel}
      pending={busy}
      onConfirm={onConfirm}
    />
  )
}
