import type { SessionEndReason } from '@/lib/api-client'

/**
 * Áreas de trabajo de SCIEM.
 *
 * Cada área tiene su propia navegación y su propio juego de rutas. No se
 * mezclan: una pantalla pertenece a un área, nunca a las dos. El área sale
 * del rol de la sesión (ver `areaForRole`).
 */
export type Area = 'docente' | 'auxiliar' | 'administrador'

export const AREA_LABELS: Record<Area, string> = {
  docente: 'Docente',
  auxiliar: 'Auxiliar',
  administrador: 'Administrador',
}

/** Nombres de rol tal como los devuelve el backend (`rol.nombre_rol`). */
export type RoleName = 'Administrador' | 'Docente' | 'Auxiliar' | 'Invitado' | 'Auxiliar temporal'

/** Usuario que la aplicación muestra como conectado (avatar y nombre del sidebar). */
export interface CurrentUser {
  nombre: string
  /** Iniciales para el avatar, que es lo único que el diseño muestra. */
  iniciales: string
  area: Area
  /** Nombre del rol para mostrar («Docente invitado» en lugar del interno «Invitado»); sin sesión no hay. */
  rolEtiqueta?: string
}

/*
 * ---------------------------------------------------------------------------
 * Formas de la API de autenticación (docs/api/autenticacion.md)
 * ---------------------------------------------------------------------------
 */

export interface SessionUser {
  id_usuario: string
  cod_sis: string
  nombre: string
  apellido_paterno: string
  apellido_materno: string | null
  nombre_completo: string
  correo: string
  estado: string
  /** `true` mientras la cuenta use la contraseña temporal que le entregó el Administrador. */
  debe_cambiar_contrasenia: boolean
}

export interface SessionRole {
  id_rol: number
  nombre_rol: string
}

/** POST /api/auth/login */
export interface LoginResponse {
  data: {
    usuario: SessionUser
    rol: SessionRole
    token: string
    tipo_token: 'Bearer'
    /** ISO 8601; `null` si el backend no configura vencimiento. */
    expira_en: string | null
  }
  mensaje?: string
}

/** Permisos del rol vigente y pantallas que habilitan. */
export interface Navigation {
  permisos: string[]
  interfaces: string[]
}

/** GET /api/auth/yo */
export interface MeResponse {
  data: {
    usuario: SessionUser
    rol: SessionRole
    navegacion: Navigation
    password_confirmado_en: string | null
  }
}

/** POST /api/auth/logout */
export interface LogoutResponse {
  data: { sesion_cerrada: boolean }
  mensaje?: string
}

/** POST /api/auth/confirmar-password */
export interface ConfirmPasswordResponse {
  data: { password_confirmado_en: string }
  mensaje?: string
}

/** POST /api/auth/cambiar-contrasenia */
export interface ChangePasswordResponse {
  data: { debe_cambiar_contrasenia: false }
  mensaje?: string
}

/** Cuerpo de POST /api/auth/cambiar-contrasenia. */
export interface ChangePasswordInput {
  contrasenia_actual: string
  contrasenia_nueva: string
  contrasenia_nueva_confirmation: string
}

/*
 * ---------------------------------------------------------------------------
 * Estado de la sesión en el cliente
 * ---------------------------------------------------------------------------
 */

/**
 * - `verificando`: hay un token guardado y se está comprobando con GET /auth/yo.
 * - `anonimo`: sin sesión; toda ruta protegida redirige al login.
 * - `autenticado`: sesión vigente.
 * - `expirada`: una petición con token recibió 401; se redirige al login con el aviso «Su sesión expiró».
 */
export type AuthStatus = 'verificando' | 'anonimo' | 'autenticado' | 'expirada'

export interface AuthState {
  usuario: SessionUser | null
  rol: SessionRole | null
  token: string | null
  estado: AuthStatus
  /** Solo con `estado: 'expirada'`: por qué terminó la sesión si no fue un simple 401. */
  motivoSesion?: SessionEndReason
}

/**
 * Por qué falló un inicio de sesión; la pantalla elige cómo mostrarlo.
 *
 * - `credenciales` (401): SIS o contraseña incorrectos; no revela si la cuenta existe.
 * - `cuenta-inactiva` (403): la cuenta está dada de baja; reintentar no sirve.
 * - `sin-rol` (403): la cuenta no tiene rol vigente; hay que pedirlo al Administrador.
 * - `cuenta-temporal-vencida` (403): la cuenta de un auxiliar temporal ya no está vigente; no se reactiva.
 * - `limitado` (429): demasiados intentos; trae `retryAfter` en segundos.
 * - `indisponible`: la petición no se completó (sin conexión, 15 s sin respuesta) o el servidor falló
 *   (5xx). No dice nada de la cuenta: se conserva lo escrito y se ofrece reintentar.
 * - `desconocido`: cualquier otra respuesta.
 */
export type LoginFailureKind =
  | 'credenciales'
  | 'cuenta-inactiva'
  | 'sin-rol'
  | 'cuenta-temporal-vencida'
  | 'limitado'
  | 'indisponible'
  | 'desconocido'

export interface LoginFailure {
  kind: LoginFailureKind
  message: string
  /** Segundos de espera; solo en `limitado`. Sin `Retry-After` en la respuesta se asumen 60. */
  retryAfter?: number
}
