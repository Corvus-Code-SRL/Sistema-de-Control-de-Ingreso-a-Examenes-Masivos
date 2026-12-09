/** Dos vencimientos separados por menos que esto son el mismo momento: suena solo el aviso oficial. */
export const SAME_MOMENT_MS = 8_000

/** Una alarma que no pudo sonar a su hora (pantalla bloqueada, audio sin activar) todavía suena hasta aquí. */
export const LATE_SOUND_MS = 120_000

/** El aviso en pantalla de un cronómetro agotado se muestra al volver, aunque ya no tenga sentido que suene. */
export const LATE_NOTICE_MS = 30 * 60_000
