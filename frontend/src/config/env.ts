/**
 * Configuración de entorno del cliente.
 *
 * Se lee una sola vez y desde un único sitio: ningún módulo accede a
 * `import.meta.env` por su cuenta.
 */
const DEFAULT_ATTENDANCE_POLL_INTERVAL_MS = 10_000
const DEFAULT_EXAM_SCHEDULE_POLL_ACTIVE_MS = 3_000
const DEFAULT_EXAM_SCHEDULE_POLL_INACTIVE_MS = 15_000

/** Milisegundos de un intervalo de sondeo; un valor inválido usa el predeterminado. */
function pollInterval(value: string | undefined, fallback: number): number {
  const parsed = Number(value)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback
}

export const env = {
  /*
   * Por defecto, el mismo origen que la página: en producción Apache sirve el frontend y la API juntos, y en
   * desarrollo el proxy de Vite reenvía /api al backend. Si se configura otro subdominio para la API, ambas
   * URL deben usar HTTPS, CORS debe permitir el origen exacto del frontend y el sitio debe compartir dominio
   * registrable para que viaje la cookie SameSite=Strict.
   */
  apiUrl: import.meta.env.VITE_API_URL || '/api',
  attendancePollIntervalMs: pollInterval(
    import.meta.env.VITE_ATTENDANCE_POLL_INTERVAL_MS,
    DEFAULT_ATTENDANCE_POLL_INTERVAL_MS
  ),
  /** Milisegundos entre consultas del horario oficial con un examen EN_CURSO (HU-047). */
  examSchedulePollActiveMs: pollInterval(
    import.meta.env.VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS,
    DEFAULT_EXAM_SCHEDULE_POLL_ACTIVE_MS
  ),
  /** Milisegundos entre consultas del horario oficial sin exámenes en curso (HU-047). */
  examSchedulePollInactiveMs: pollInterval(
    import.meta.env.VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS,
    DEFAULT_EXAM_SCHEDULE_POLL_INACTIVE_MS
  ),
  /**
   * Correo de soporte de la pantalla de acceso; `null` si no se configuró, y entonces no se ofrece
   * contacto por correo. Se lee al usarse para que cada despliegue (y cada prueba) fije el suyo.
   */
  get supportEmail(): string | null {
    return (import.meta.env.VITE_SUPPORT_EMAIL ?? '').trim() || null
  },
  /**
   * Dirección pública de SCIEM (sin barra final) para armar los enlaces que se entregan a otras personas, como el
   * ingreso de un auxiliar temporal. Sin `VITE_PUBLIC_APP_URL` es el origen de la página, que en producción es el
   * mismo donde Apache sirve la SPA y la API.
   */
  get publicAppUrl(): string {
    const configured = (import.meta.env.VITE_PUBLIC_APP_URL ?? '').trim().replace(/\/+$/, '')

    return configured || window.location.origin
  },
}
