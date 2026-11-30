import { createContext, useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import {
  ApiError,
  INACTIVE_ACCOUNT_MOTIVO,
  TEMPORARY_ACCOUNT_ENDED_MOTIVO,
  configureSessionHandlers,
  type SessionEndReason,
} from '@/lib/api-client'
import { changePassword, confirmPassword, getSession, login, logout } from '../services/authService'
import { clearSessionHint, hasSessionHint, markSession } from '../services/sessionHint'
import type { AuthState, ChangePasswordInput, SessionRole } from '../types/auth.types'

/**
 * Sesión de la aplicación (RNF-02).
 *
 * Todas las rutas del backend (salvo el login) exigen sesión: sin ella, ProtectedRoute manda al
 * login y recuerda la ruta para volver a ella al entrar. El token vive en una cookie httpOnly que
 * pone el servidor: este proveedor nunca lo ve, solo sabe si hay sesión.
 *
 * Estados (`estado`):
 * - `verificando`: hubo una sesión en este navegador y se comprueba con GET /auth/yo antes de pintar las
 *   rutas, para no mostrar un instante la pantalla equivocada en cada recarga.
 * - `anonimo`: sin sesión.
 * - `autenticado`: sesión vigente.
 * - `expirada`: una petición de la sesión recibió 401. La sesión ya no sirve: ProtectedRoute redirige
 *   al login, que muestra «Su sesión expiró», y tras entrar se vuelve a la ruta en la que estaba.
 *   Si la respuesta fue un 403 `cuenta_inactiva` (la cuenta se deshabilitó con la sesión abierta), el
 *   flujo es el mismo y `motivoSesion` hace que el login muestre «Su cuenta está inactiva…».
 *
 * Contraseña temporal (HU-001): mientras `usuario.debe_cambiar_contrasenia` sea `true` la sesión está
 * `autenticado` pero el servidor rechaza todo salvo cambiar la contraseña. El indicador llega con el
 * login y con GET /auth/yo, y un 403 `cambio_de_clave_pendiente` en cualquier petición lo enciende.
 * El router no deja salir de la pantalla de cambio hasta que `cambiarContrasenia` lo apaga.
 */

export interface IniciarSesionOptions {
  /** Se llama cuando el servidor aceptó las credenciales, antes de pedir el rol a GET /auth/yo. */
  onCredentialsAccepted?: () => void
}

export interface AuthContextValue extends AuthState {
  /**
   * Inicia sesión y devuelve el rol vigente, que sale de GET /auth/yo y nunca del código SIS.
   * Rechaza con `ApiError` si el servidor no acepta las credenciales o si /yo falla.
   */
  iniciarSesion: (
    codSis: string,
    password: string,
    options?: IniciarSesionOptions
  ) => Promise<SessionRole>
  /** Cierra la sesión del servidor y la local; si el servidor falla, la local se cierra igual. */
  cerrarSesion: () => Promise<void>
  /** Rechaza con `ApiError` (422) si la contraseña es incorrecta. */
  confirmarPassword: (password: string) => Promise<void>
  /**
   * Cambia la contraseña propia y, si el servidor la acepta, libera la sesión del cambio pendiente.
   * Rechaza con `ApiError` (422) con los campos que no cumplen las reglas.
   */
  cambiarContrasenia: (input: ChangePasswordInput) => Promise<void>
}

const ANONYMOUS: AuthState = { usuario: null, rol: null, estado: 'anonimo' }

/**
 * El valor por defecto deja montar pantallas fuera del proveedor, que es lo que hacen las
 * pruebas de las páginas: se comportan como una app sin sesión.
 */
export const AuthContext = createContext<AuthContextValue>({
  ...ANONYMOUS,
  iniciarSesion: () => Promise.reject(new Error('AuthProvider no está montado.')),
  cerrarSesion: () => Promise.resolve(),
  confirmarPassword: () => Promise.reject(new Error('AuthProvider no está montado.')),
  cambiarContrasenia: () => Promise.reject(new Error('AuthProvider no está montado.')),
})

function initialState(): AuthState {
  return hasSessionHint() ? { ...ANONYMOUS, estado: 'verificando' } : ANONYMOUS
}

/** Estados en los que las peticiones van con la sesión: la cookie se envía sola, esto decide cómo leer un 401. */
function holdsSession(state: AuthState): boolean {
  return state.estado === 'verificando' || state.estado === 'autenticado'
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<AuthState>(initialState)

  // El cliente HTTP lee de aquí si hay sesión, no del estado, para no depender de un render.
  const sessionRef = useRef<boolean>(holdsSession(state))

  const apply = useCallback((next: AuthState) => {
    sessionRef.current = holdsSession(next)
    setState(next)
  }, [])

  const expire = useCallback((reason?: SessionEndReason) => {
    if (!sessionRef.current) return

    clearSessionHint()
    sessionRef.current = false
    setState((previous) => ({ ...previous, estado: 'expirada', motivoSesion: reason }))
  }, [])

  const requirePasswordChange = useCallback(() => {
    setState((previous) =>
      previous.usuario && !previous.usuario.debe_cambiar_contrasenia
        ? { ...previous, usuario: { ...previous.usuario, debe_cambiar_contrasenia: true } }
        : previous
    )
  }, [])

  const handlers = useRef({
    hasSession: () => sessionRef.current,
    onSessionExpired: expire,
    onPasswordChangeRequired: requirePasswordChange,
  })

  /*
   * Se registra al renderizar por primera vez (los hijos montan y piden datos antes que los
   * efectos de este componente) y otra vez en el efecto, por si StrictMode lo dio de baja.
   */
  useState(() => configureSessionHandlers(handlers.current))

  useEffect(() => {
    configureSessionHandlers(handlers.current)

    return () => configureSessionHandlers(null)
  }, [])

  useEffect(() => {
    if (!hasSessionHint()) return

    const controller = new AbortController()

    getSession(controller.signal)
      .then(({ data }) => {
        apply({ usuario: data.usuario, rol: data.rol, estado: 'autenticado' })
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return

        // Una cuenta deshabilitada ya dejó la sesión como expirada (el cliente HTTP lo avisó): se
        // conserva para que el login muestre por qué, en vez de volver a anónimo sin mensaje.
        const endedByAccount =
          error instanceof ApiError &&
          error.isForbidden &&
          (error.motivo === INACTIVE_ACCOUNT_MOTIVO || error.motivo === TEMPORARY_ACCOUNT_ENDED_MOTIVO)

        if (endedByAccount) return

        // Una sesión vencida o una cuenta que ya no puede entrar no son culpa del usuario: se
        // descarta sin mensaje. Un fallo de red o un 500 no prueba nada: el indicador se conserva.
        if (error instanceof ApiError && (error.isUnauthorized || error.isForbidden)) {
          clearSessionHint()
        }

        apply(ANONYMOUS)
      })

    return () => controller.abort()
  }, [apply])

  const iniciarSesion = useCallback(
    async (codSis: string, password: string, options?: IniciarSesionOptions) => {
      await login(codSis, password)

      /*
       * El servidor ya dejó la cookie con el token; /yo la lleva sola. La sesión solo pasa a
       * `autenticado` cuando /yo responde, porque el rol y la navegación salen de ahí; si /yo falla,
       * no queda nada a medias y la pantalla vuelve al formulario con el error.
       */
      markSession()
      sessionRef.current = true
      options?.onCredentialsAccepted?.()

      try {
        const { data: session } = await getSession()

        apply({
          usuario: session.usuario,
          rol: session.rol,
          estado: 'autenticado',
        })

        return session.rol
      } catch (error) {
        clearSessionHint()
        sessionRef.current = false

        throw error
      }
    },
    [apply]
  )

  const cerrarSesion = useCallback(async () => {
    try {
      await logout()
    } catch {
      // La sesión puede estar ya muerta o no haber red: la sesión local se cierra de todos modos.
    } finally {
      clearSessionHint()
      apply(ANONYMOUS)
    }
  }, [apply])

  const confirmarPassword = useCallback(async (password: string) => {
    await confirmPassword(password)
  }, [])

  const cambiarContrasenia = useCallback(async (input: ChangePasswordInput) => {
    await changePassword(input)

    setState((previous) =>
      previous.usuario
        ? { ...previous, usuario: { ...previous.usuario, debe_cambiar_contrasenia: false } }
        : previous
    )
  }, [])

  const value = useMemo(
    () => ({ ...state, iniciarSesion, cerrarSesion, confirmarPassword, cambiarContrasenia }),
    [state, iniciarSesion, cerrarSesion, confirmarPassword, cambiarContrasenia]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
