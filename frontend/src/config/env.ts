/**
 * Configuración de entorno del cliente.
 *
 * Se lee una sola vez y desde un único sitio: ningún módulo accede a
 * `import.meta.env` por su cuenta.
 */
export const env = {
  /*
   * Por defecto, el mismo origen que la página: en producción Apache sirve el frontend y la API juntos, y en
   * desarrollo el proxy de Vite reenvía /api al backend. La cookie de sesión (SameSite=Strict) lo exige.
   */
  apiUrl: import.meta.env.VITE_API_URL || '/api',
  /**
   * Correo de soporte de la pantalla de acceso; `null` si no se configuró, y entonces no se ofrece
   * contacto por correo. Se lee al usarse para que cada despliegue (y cada prueba) fije el suyo.
   */
  get supportEmail(): string | null {
    return (import.meta.env.VITE_SUPPORT_EMAIL ?? '').trim() || null
  },
}
