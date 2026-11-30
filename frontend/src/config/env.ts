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
  apiUrl: import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api',
  attendancePollIntervalMs: attendancePollInterval(import.meta.env.VITE_ATTENDANCE_POLL_INTERVAL_MS),
} as const
