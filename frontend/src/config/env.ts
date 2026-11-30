/**
 * Configuración de entorno del cliente.
 *
 * Se lee una sola vez y desde un único sitio: ningún módulo accede a
 * `import.meta.env` por su cuenta.
 */
const DEFAULT_ATTENDANCE_POLL_INTERVAL_MS = 10_000

/** Milisegundos entre actualizaciones del seguimiento de ingreso; un valor inválido usa el predeterminado. */
function attendancePollInterval(value: string | undefined): number {
  const parsed = Number(value)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : DEFAULT_ATTENDANCE_POLL_INTERVAL_MS
}

export const env = {
  /*
   * Por defecto, el mismo origen que la página: en producción Apache sirve el frontend y la API juntos, y en
   * desarrollo el proxy de Vite reenvía /api al backend. La cookie de sesión (SameSite=Strict) lo exige.
   */
  apiUrl: import.meta.env.VITE_API_URL || '/api',
  attendancePollIntervalMs: attendancePollInterval(import.meta.env.VITE_ATTENDANCE_POLL_INTERVAL_MS),
  /**
   * Correo de soporte de la pantalla de acceso; `null` si no se configuró, y entonces no se ofrece
   * contacto por correo. Se lee al usarse para que cada despliegue (y cada prueba) fije el suyo.
   */
  get supportEmail(): string | null {
    return (import.meta.env.VITE_SUPPORT_EMAIL ?? '').trim() || null
  },
}
