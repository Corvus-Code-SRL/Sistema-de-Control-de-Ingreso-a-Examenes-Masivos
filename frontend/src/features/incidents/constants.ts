/** Intervalo de consulta de las situaciones del examen en curso; también la base del retroceso tras un error. */
export const SITUATIONS_POLL_MS = 5000
/** Tope del retroceso tras errores consecutivos al consultar las situaciones. */
export const SITUATIONS_MAX_RETRY_MS = 30000
