import type { AccountStatus, UserAccount } from '../types/users.types'
import { isTemporaryAccount } from './accountRoles'

/** Valor de `?estado=` cuando no se filtra por estado. */
export const ALL_STATUSES = 'todos'

export const STATUS_FILTER_OPTIONS: ReadonlyArray<{ value: string; label: string }> = [
  { value: ALL_STATUSES, label: 'Todos los estados' },
  { value: 'ACTIVO', label: 'Activas' },
  { value: 'INACTIVO', label: 'Deshabilitadas' },
]

/** Un estado de la URL es `ACTIVO` o `INACTIVO`; cualquier otro valor se descarta. */
export function parseStatusFilter(value: string | null): AccountStatus | null {
  return value === 'ACTIVO' || value === 'INACTIVO' ? value : null
}

/**
 * ¿Puede el Administrador habilitar o deshabilitar la cuenta desde el listado?
 *
 * Quedan fuera la propia (no puede deshabilitarse) y las de auxiliar temporal, que las gestiona el docente.
 * La cuenta de sistema nunca llega al listado.
 */
export function canChangeStatus(account: UserAccount, currentUserId: string | null): boolean {
  return account.id_usuario !== currentUserId && !isTemporaryAccount(account)
}

export interface StatusChangeTexts {
  title: string
  description: string
  confirmLabel: string
  pendingLabel: string
  successTitle: string
  successDescription: string
}

/** Textos de la confirmación y del aviso según lo que se hará con la cuenta. */
export function statusChangeTexts(account: UserAccount, name: string): StatusChangeTexts {
  if (account.estado === 'ACTIVO') {
    return {
      title: `¿Deshabilitar la cuenta de ${name}?`,
      description:
        'La persona dejará de poder iniciar sesión y su sesión abierta se cerrará. Su rol y su historial no ' +
        'cambian, y podrá volver a habilitarla cuando quiera.',
      confirmLabel: 'Deshabilitar cuenta',
      pendingLabel: 'Deshabilitando…',
      successTitle: 'Cuenta deshabilitada',
      successDescription: `${name} ya no puede iniciar sesión.`,
    }
  }

  return {
    title: `¿Habilitar la cuenta de ${name}?`,
    description: 'La persona volverá a poder iniciar sesión con el rol que tiene asignado.',
    confirmLabel: 'Habilitar cuenta',
    pendingLabel: 'Habilitando…',
    successTitle: 'Cuenta habilitada',
    successDescription: `${name} ya puede iniciar sesión.`,
  }
}
