import { GUEST_ROLE, type Role, type UserAccount } from '../types/users.types'
import { isGuestCode, isTemporaryCode } from './sisCode'

/** Aviso de las cuentas de docente invitado: su rol lo fija el sistema y no se cambia. */
export const GUEST_ROLE_LOCKED_MESSAGE = 'El rol de docente invitado no se puede cambiar.'

/** Aviso de las cuentas de auxiliar temporal: las administra el docente del examen y vencen solas. */
export const TEMPORARY_ROLE_LOCKED_MESSAGE =
  'Las cuentas de auxiliar temporal las administra el docente del examen: su rol no se cambia ni se reactivan.'

type AccountLike = Pick<UserAccount, 'cod_sis'> & Partial<Pick<UserAccount, 'es_invitado' | 'es_temporal'>>

/** ¿Es una cuenta de docente invitado? Lo dice el servidor; el prefijo INV cubre una cuenta aún sin cargar. */
export function isGuestAccount(account: AccountLike): boolean {
  return account.es_invitado ?? isGuestCode(account.cod_sis)
}

/** ¿Es una cuenta de auxiliar temporal? Lo dice el servidor; el prefijo TMP cubre una cuenta aún sin cargar. */
export function isTemporaryAccount(account: AccountLike): boolean {
  return account.es_temporal ?? isTemporaryCode(account.cod_sis)
}

/** Por qué el rol de la cuenta no se puede cambiar, o `null` si sí se puede. */
export function roleLockedMessage(account: AccountLike): string | null {
  if (isTemporaryAccount(account)) return TEMPORARY_ROLE_LOCKED_MESSAGE
  if (isGuestAccount(account)) return GUEST_ROLE_LOCKED_MESSAGE

  return null
}

/**
 * Roles que admite una cuenta: la de un docente invitado solo puede ser Invitado y una cuenta con
 * código SIS nunca lo es. Es el mismo criterio que aplica el servidor al asignar el rol.
 */
export function rolesAllowedFor(roles: readonly Role[], account: AccountLike): Role[] {
  if (isTemporaryAccount(account)) return []

  const guest = isGuestAccount(account)

  return roles.filter((role) => (role.nombre_rol === GUEST_ROLE) === guest)
}
