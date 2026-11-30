/**
 * Indicador de que este navegador tiene una sesión abierta, para comprobarla con GET /auth/yo al
 * recargar sin hacer esa petición a quien nunca inició sesión.
 *
 * NO es el token: el token viaja solo en una cookie httpOnly que ningún script puede leer, así que
 * una inyección de código (XSS) no puede robarlo. Este indicador no autentica nada por sí mismo.
 *
 * Sin almacenamiento disponible (modo privado, política del navegador) la sesión sigue en la cookie,
 * pero tras recargar se pide iniciar sesión de nuevo.
 */
const STORAGE_KEY = 'sciem.auth.sesion'

/** Clave de la versión anterior, que guardaba el token en claro. Se borra en cuanto se toca la sesión. */
const LEGACY_TOKEN_KEY = 'sciem.auth.token'

export function hasSessionHint(): boolean {
  try {
    return window.localStorage.getItem(STORAGE_KEY) !== null
  } catch {
    return false
  }
}

export function markSession(): void {
  try {
    window.localStorage.removeItem(LEGACY_TOKEN_KEY)
    window.localStorage.setItem(STORAGE_KEY, '1')
  } catch {
    // Sin almacenamiento la sesión no sobrevive a la recarga.
  }
}

export function clearSessionHint(): void {
  try {
    window.localStorage.removeItem(LEGACY_TOKEN_KEY)
    window.localStorage.removeItem(STORAGE_KEY)
  } catch {
    // Nada que limpiar.
  }
}
