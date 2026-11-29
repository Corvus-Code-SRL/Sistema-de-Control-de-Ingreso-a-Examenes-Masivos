/**
 * Cuentas de auxiliar temporal (HU-067): estados, textos y formato de su vencimiento, compartidos por la sección
 * del examen y la lista de cuentas del Administrador.
 */

export const TEMPORARY_ACCOUNT_STATE = {
  ACTIVE: 'ACTIVO',
  EXPIRED: 'VENCIDO',
  DEACTIVATED: 'DESACTIVADO',
} as const

export type TemporaryAccountState = (typeof TEMPORARY_ACCOUNT_STATE)[keyof typeof TEMPORARY_ACCOUNT_STATE]

export const TEMPORARY_ACCOUNT_STATE_LABEL: Record<TemporaryAccountState, string> = {
  ACTIVO: 'Activo',
  VENCIDO: 'Vencido',
  DESACTIVADO: 'Desactivado',
}

/** Colores solo con tokens de diseño: funcionan igual en claro y oscuro. */
export const TEMPORARY_ACCOUNT_STATE_CLASS: Record<TemporaryAccountState, string> = {
  ACTIVO: 'bg-ok-soft text-ok-fg',
  VENCIDO: 'bg-warn-soft text-warn-fg',
  DESACTIVADO: 'bg-bg-app text-dis-text',
}

const LOCALE = 'es-BO'

/** Zona horaria en la que vence la cuenta: la del examen, no la del navegador. */
const EXPIRY_TIME_ZONE = 'America/La_Paz'

const expiryFormat = new Intl.DateTimeFormat(LOCALE, {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
  timeZone: EXPIRY_TIME_ZONE,
})

/** «01/12/2026, 23:59» a partir del instante ISO que entrega el servidor. */
export function formatTemporaryExpiry(isoDateTime: string): string {
  return expiryFormat.format(new Date(isoDateTime))
}
