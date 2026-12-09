import { useCallback, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { RESET_PASSWORD_GENERIC_ERROR } from '../lib/passwordReset'
import { resetAccountPassword } from '../services/usersService'
import type { ResetPasswordResult, UserAccount } from '../types/users.types'

/**
 * Confirmación y ejecución de «Restablecer contraseña» sobre una cuenta del listado.
 *
 * `ask` abre la confirmación y `confirm` la ejecuta. Si sale bien, la contraseña temporal queda en `result`
 * hasta que se cierra con `closeResult`: solo vive en memoria mientras el diálogo está abierto. El error del
 * servidor (409: cuenta deshabilitada o de auxiliar temporal) se muestra en la misma confirmación.
 */
export function usePasswordReset() {
  const [pending, setPending] = useState<UserAccount | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<ResetPasswordResult | null>(null)

  const ask = useCallback((account: UserAccount) => {
    setError(null)
    setPending(account)
  }, [])

  const dismiss = useCallback(() => {
    setPending(null)
    setError(null)
  }, [])

  const closeResult = useCallback(() => setResult(null), [])

  const confirm = useCallback(async () => {
    if (pending === null || busy) return

    setBusy(true)
    setError(null)

    try {
      const reset = await resetAccountPassword(pending.id_usuario)

      setPending(null)
      setResult(reset)
    } catch (cause) {
      setError(
        cause instanceof ApiError && cause.status >= 400 && cause.status < 500
          ? cause.message
          : RESET_PASSWORD_GENERIC_ERROR
      )
    } finally {
      setBusy(false)
    }
  }, [pending, busy])

  return { pending, busy, error, result, ask, dismiss, confirm, closeResult }
}
