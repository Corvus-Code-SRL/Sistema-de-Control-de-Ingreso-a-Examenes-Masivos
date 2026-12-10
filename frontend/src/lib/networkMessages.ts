import { ApiError } from '@/lib/api-client'

/** Textos de los fallos de red, compartidos por el marco de la aplicación y los registros de ingreso. */
export const NETWORK_MESSAGES = {
  offline: 'Sin conexión. No se puede verificar ni registrar hasta que vuelva la red',
  unconfirmedEntry:
    'No se pudo saber si el ingreso quedó guardado. Vuelva a verificar al estudiante: es seguro, no se registra dos veces',
} as const

/**
 * Si un registro de ingreso falló por red, el servidor pudo haberlo guardado: devuelve ese aviso.
 * Con cualquier otro fallo devuelve `null` y cada pantalla muestra su propio mensaje.
 */
export function unconfirmedEntryMessage(cause: unknown): string | null {
  return cause instanceof ApiError && cause.isNetworkFailure ? NETWORK_MESSAGES.unconfirmedEntry : null
}
