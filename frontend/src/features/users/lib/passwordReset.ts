import type { UserAccount } from '../types/users.types'
import { isTemporaryAccount } from './accountRoles'

/** Aviso de la cuenta propia: el Administrador no restablece su contraseña, se la restablece otro Administrador. */
export const OWN_ACCOUNT_RESET_MESSAGE = 'La contraseña de su propia cuenta se la restablece otro Administrador.'

/** Aviso de las cuentas de auxiliar temporal: su contraseña la regenera el docente desde el examen. */
export const TEMPORARY_ACCOUNT_RESET_MESSAGE =
  'La contraseña de un auxiliar temporal la regenera el docente desde el examen.'

/** Aviso de las cuentas deshabilitadas: primero se habilitan desde «Modificar rol». */
export const DISABLED_ACCOUNT_RESET_MESSAGE = 'Habilite la cuenta antes de restablecer su contraseña.'

/**
 * Por qué el Administrador no puede restablecer la contraseña de la cuenta, o `null` si sí puede.
 *
 * Es el mismo criterio que aplica el servidor: quedan fuera la propia, las de auxiliar temporal y las deshabilitadas.
 */
export function resetPasswordLockedMessage(account: UserAccount, currentUserId: string | null): string | null {
  if (account.id_usuario === currentUserId) return OWN_ACCOUNT_RESET_MESSAGE
  if (isTemporaryAccount(account)) return TEMPORARY_ACCOUNT_RESET_MESSAGE
  if (account.estado !== 'ACTIVO') return DISABLED_ACCOUNT_RESET_MESSAGE

  return null
}

export const RESET_PASSWORD_LABEL = 'Restablecer contraseña'

export const RESET_PASSWORD_PENDING_LABEL = 'Restableciendo…'

export const RESET_PASSWORD_DESCRIPTION =
  'Se generará una contraseña temporal para entregarle. La actual dejará de servir, su sesión abierta se ' +
  'cerrará y, al ingresar, deberá cambiar la temporal por una propia.'

export const RESET_PASSWORD_RESULT_TITLE = 'Contraseña restablecida'

export const RESET_PASSWORD_RESULT_NOTICE =
  'Entréguela solo a la persona dueña de la cuenta. No se volverá a mostrar: si se pierde, restablézcala de nuevo.'

export const RESET_PASSWORD_GENERIC_ERROR = 'No se pudo restablecer la contraseña. Intente nuevamente.'

export function resetPasswordTitle(name: string): string {
  return `¿Restablecer la contraseña de ${name}?`
}

export function resetPasswordButtonLabel(name: string): string {
  return `${RESET_PASSWORD_LABEL} de ${name}`
}
