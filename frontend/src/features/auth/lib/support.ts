import { env } from '@/config/env'

/**
 * Salida de soporte de la pantalla de acceso.
 *
 * El correo sale de `VITE_SUPPORT_EMAIL`: hoy el del equipo y, en producción, el que defina la UMSS, sin
 * tocar el código. Sin correo configurado cada función devuelve `null` y la pantalla no ofrece un enlace
 * que abriría un borrador hacia nadie. El Administrador de cada facultad no tiene una dirección propia en
 * ningún documento, así que los avisos «escribir al Administrador» van a soporte, con el asunto y el código
 * SIS prellenados.
 */
export function supportEmail(): string | null {
  return env.supportEmail
}

function mailto(subject: string, body?: string): string | null {
  const address = supportEmail()

  if (address === null) return null

  const params = [`subject=${encodeURIComponent(subject)}`]

  if (body) {
    params.push(`body=${encodeURIComponent(body)}`)
  }

  return `mailto:${address}?${params.join('&')}`
}

/** Cuenta inactiva: pedir al Administrador que la reactive. */
export function inactiveAccountMailto(sis: string): string | null {
  return mailto(
    `Cuenta inactiva en SCIEM · SIS ${sis}`,
    `Mi cuenta ${sis} figura como inactiva. Solicito que se revise su reactivación.`
  )
}

/** Cuenta sin rol: pedir la asignación, con el SIS y la fecha de la solicitud. */
export function roleRequestMailto(sis: string, date: Date): string | null {
  const day = date.toLocaleDateString('es-BO')

  return mailto(
    `Solicitud de rol en SCIEM · SIS ${sis}`,
    `Solicito la asignación de un rol para la cuenta ${sis}.\nFecha de la solicitud: ${day}`
  )
}

/**
 * «¿Problemas para ingresar?»: la única salida de la pantalla de acceso. No hay recuperación de contraseña
 * (la restablece el Administrador), así que tampoco hay un «¿Olvidó su contraseña?» que la ofrezca.
 */
export function supportMailto(sis?: string): string | null {
  return mailto(sis ? `Ayuda para ingresar a SCIEM · SIS ${sis}` : 'Ayuda para ingresar a SCIEM')
}
