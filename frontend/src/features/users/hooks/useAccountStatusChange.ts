import { useCallback, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { statusChangeTexts } from '../lib/accountStatus'
import { changeAccountStatus } from '../services/usersService'
import { accountFullName, type UserAccount } from '../types/users.types'
import type { ToastMessage } from '../components/SuccessToast'

const GENERIC_ERROR = 'No se pudo cambiar el estado de la cuenta. Intente nuevamente.'

/**
 * Confirmación y ejecución de «Habilitar» y «Deshabilitar» sobre una cuenta del listado.
 *
 * `ask` abre la confirmación, `confirm` la ejecuta y, si sale bien, avisa con `onDone` para recargar la lista.
 * El error del servidor (409: última administradora, ya cambiada por otro) se muestra en la misma confirmación.
 */
export function useAccountStatusChange(onDone: (message: ToastMessage) => void) {
  const [pending, setPending] = useState<UserAccount | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const ask = useCallback((account: UserAccount) => {
    setError(null)
    setPending(account)
  }, [])

  const dismiss = useCallback(() => {
    setPending(null)
    setError(null)
  }, [])

  const confirm = useCallback(async () => {
    if (pending === null || busy) return

    const name = accountFullName(pending)
    const texts = statusChangeTexts(pending, name)

    setBusy(true)
    setError(null)

    try {
      await changeAccountStatus(pending.id_usuario, pending.estado === 'ACTIVO' ? 'deshabilitar' : 'habilitar')
      setPending(null)
      onDone({ title: texts.successTitle, description: texts.successDescription })
    } catch (cause) {
      setError(cause instanceof ApiError && cause.status >= 400 && cause.status < 500 ? cause.message : GENERIC_ERROR)
    } finally {
      setBusy(false)
    }
  }, [pending, busy, onDone])

  return { pending, busy, error, ask, dismiss, confirm }
}
