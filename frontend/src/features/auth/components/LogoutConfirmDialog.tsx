import { useState } from 'react'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'

interface LogoutConfirmDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** Cierra la sesión: `cerrarSesion` de useAuth, que no rechaza aunque el servidor no responda. */
  logout: () => Promise<void>
  /** Después de cerrar la sesión (en el servidor y aquí): llevar al login, cerrar el menú móvil… */
  onLoggedOut: () => void
}

/**
 * Segundo paso para cerrar sesión. El botón vive en el menú, que en el celular se recorre con el pulgar: un
 * toque accidental sacaría al auxiliar del control de ingreso a mitad del examen.
 */
export function LogoutConfirmDialog({ open, onOpenChange, logout, onLoggedOut }: LogoutConfirmDialogProps) {
  const [pending, setPending] = useState(false)

  async function confirm() {
    setPending(true)

    try {
      await logout()
    } finally {
      setPending(false)
    }

    onOpenChange(false)
    onLoggedOut()
  }

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={onOpenChange}
      title="¿Cerrar sesión?"
      description="Tendrá que ingresar de nuevo con su código SIS y su contraseña."
      confirmLabel="Cerrar sesión"
      pendingLabel="Cerrando sesión…"
      tone="danger"
      pending={pending}
      onConfirm={confirm}
    />
  )
}
