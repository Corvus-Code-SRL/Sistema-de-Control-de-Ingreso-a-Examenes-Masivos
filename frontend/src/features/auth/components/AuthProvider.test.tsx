import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it } from 'vitest'
import { apiClient } from '@/lib/api-client'
import { mockApiWith } from '@/test/http'
import {
  SESSION_HINT_KEY,
  loginBody,
  loginErrors,
  meBody,
  passwordChangeRequired,
} from '@/test/authFixtures'
import { AuthProvider } from './AuthProvider'
import { useAuth } from '../hooks/useAuth'

function Probe() {
  const { estado, motivoSesion, usuario, rol, iniciarSesion, cerrarSesion } = useAuth()

  return (
    <div>
      <p data-testid="estado">{estado}</p>
      <p data-testid="motivo">{motivoSesion ?? '—'}</p>
      <p data-testid="usuario">{usuario?.nombre_completo ?? '—'}</p>
      <p data-testid="rol">{rol?.nombre_rol ?? '—'}</p>
      <button onClick={() => iniciarSesion('10452', 'password').catch(() => undefined)}>entrar</button>
      <button onClick={() => cerrarSesion()}>salir</button>
    </div>
  )
}

const estado = () => screen.getByTestId('estado').textContent

describe('AuthProvider — rehidratación', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it('sin indicador de sesión arranca anónimo y no consulta nada', () => {
    const { calls } = mockApiWith(() => undefined)

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    expect(estado()).toBe('anonimo')
    expect(calls).toHaveLength(0)
  })

  it('con indicador de sesión queda «verificando» hasta que GET /auth/yo responde', async () => {
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    const { calls } = mockApiWith(() => ({ body: meBody('docente') }))

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    // Antes de que responda el servidor no se sabe si la sesión sigue viva.
    expect(estado()).toBe('verificando')

    await waitFor(() => expect(estado()).toBe('autenticado'))

    expect(screen.getByTestId('usuario')).toHaveTextContent('Marcelo Quiroga Andrade')
    expect(screen.getByTestId('rol')).toHaveTextContent('Docente')
    expect(calls[0].url).toMatch(/\/auth\/yo$/)
    expect(calls[0].headers['X-Requested-With']).toBe('XMLHttpRequest')
    expect(calls[0].headers).not.toHaveProperty('Authorization')
  })

  it('un token vencido (401 en /yo) se descarta en silencio y la app sigue como anónima', async () => {
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(() => ({ status: 401, body: { message: 'Unauthenticated.' } }))

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await waitFor(() => expect(estado()).toBe('anonimo'))

    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('una cuenta deshabilitada (403 cuenta_inactiva en /yo) deja la sesión expirada con su motivo', async () => {
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(() => loginErrors.inactive)

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await waitFor(() => expect(estado()).toBe('expirada'))

    expect(screen.getByTestId('motivo')).toHaveTextContent('cuenta_inactiva')
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
  })

  it('una cuenta temporal vencida (403 en /yo) deja la sesión expirada con su motivo', async () => {
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(() => ({
      status: 403,
      body: { message: 'Esta cuenta temporal ya no está vigente.', motivo: 'cuenta_temporal_vencida' },
    }))

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await waitFor(() => expect(estado()).toBe('expirada'))

    expect(screen.getByTestId('motivo')).toHaveTextContent('cuenta_temporal_vencida')
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
  })

  it('un fallo de red al verificar no borra el indicador de sesión', async () => {
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(() => ({ status: 500, body: {} }))

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await waitFor(() => expect(estado()).toBe('anonimo'))

    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBe('1')
  })
})

describe('AuthProvider — iniciar y cerrar sesión', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it('iniciar sesión marca la sesión y deja usuario y rol en el estado', async () => {
    const user = userEvent.setup()
    mockApiWith(() => ({ body: loginBody('docente') }))

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await user.click(screen.getByRole('button', { name: 'entrar' }))

    await waitFor(() => expect(estado()).toBe('autenticado'))

    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBe('1')
    expect(screen.getByTestId('rol')).toHaveTextContent('Docente')
  })

  it('un login rechazado no deja rastro de sesión', async () => {
    const user = userEvent.setup()
    mockApiWith(() => loginErrors.credentials)

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )

    await user.click(screen.getByRole('button', { name: 'entrar' }))

    await waitFor(() => expect(estado()).toBe('anonimo'))
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
  })

  it('cerrar sesión llama a /auth/logout y limpia la sesión guardada', async () => {
    const user = userEvent.setup()
    window.localStorage.setItem(SESSION_HINT_KEY, 'tok')
    const { calls } = mockApiWith(({ url }) =>
      url.endsWith('/auth/yo')
        ? { body: meBody('docente') }
        : { body: { data: { sesion_cerrada: true } } }
    )

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )
    await waitFor(() => expect(estado()).toBe('autenticado'))

    await user.click(screen.getByRole('button', { name: 'salir' }))

    await waitFor(() => expect(estado()).toBe('anonimo'))

    const logout = calls.find((call) => call.url.endsWith('/auth/logout'))

    expect(logout?.method).toBe('POST')
    expect(logout?.headers['X-Requested-With']).toBe('XMLHttpRequest')
    expect(logout?.headers).not.toHaveProperty('Authorization')
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
  })

  it('si el servidor falla al cerrar, la sesión local se cierra igual', async () => {
    const user = userEvent.setup()
    window.localStorage.setItem(SESSION_HINT_KEY, 'tok')
    mockApiWith(({ url }) =>
      url.endsWith('/auth/yo') ? { body: meBody('docente') } : { status: 500, body: {} }
    )

    render(
      <AuthProvider>
        <Probe />
      </AuthProvider>
    )
    await waitFor(() => expect(estado()).toBe('autenticado'))

    await user.click(screen.getByRole('button', { name: 'salir' }))

    await waitFor(() => expect(estado()).toBe('anonimo'))
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBeNull()
  })
})

describe('AuthProvider — contraseña temporal (HU-001)', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  function PendingProbe() {
    const { estado, usuario, iniciarSesion, cambiarContrasenia } = useAuth()

    return (
      <div>
        <p data-testid="estado">{estado}</p>
        <p data-testid="pendiente">{String(usuario?.debe_cambiar_contrasenia ?? '—')}</p>
        <button onClick={() => iniciarSesion('10452', 'Temporal2026').catch(() => undefined)}>entrar</button>
        <button onClick={() => apiClient('/materias').catch(() => undefined)}>consultar</button>
        <button
          onClick={() =>
            cambiarContrasenia({
              contrasenia_actual: 'Temporal2026',
              contrasenia_nueva: 'ClaveNueva2026',
              contrasenia_nueva_confirmation: 'ClaveNueva2026',
            }).catch(() => undefined)
          }
        >
          cambiar
        </button>
      </div>
    )
  }

  const pending = () => screen.getByTestId('pendiente').textContent

  it('el login y /auth/yo traen el indicador y la sesión sigue autenticada', async () => {
    const user = userEvent.setup()
    mockApiWith(({ url }) =>
      url.endsWith('/auth/login')
        ? { body: loginBody('docente', true) }
        : { body: meBody('docente', true) }
    )

    render(
      <AuthProvider>
        <PendingProbe />
      </AuthProvider>
    )

    await user.click(screen.getByRole('button', { name: 'entrar' }))

    await waitFor(() => expect(estado()).toBe('autenticado'))
    expect(pending()).toBe('true')
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBe('1')
  })

  it('un 403 cambio_de_clave_pendiente enciende el indicador sin cerrar la sesión', async () => {
    const user = userEvent.setup()
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(({ url }) => (url.endsWith('/auth/yo') ? { body: meBody('docente') } : passwordChangeRequired))

    render(
      <AuthProvider>
        <PendingProbe />
      </AuthProvider>
    )

    await waitFor(() => expect(estado()).toBe('autenticado'))
    expect(pending()).toBe('false')

    await user.click(screen.getByRole('button', { name: 'consultar' }))

    await waitFor(() => expect(pending()).toBe('true'))
    expect(estado()).toBe('autenticado')
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBe('1')
  })

  it('cambiar la contraseña apaga el indicador y conserva el token', async () => {
    const user = userEvent.setup()
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    const { calls } = mockApiWith(({ url }) =>
      url.endsWith('/auth/yo')
        ? { body: meBody('docente', true) }
        : { body: { data: { debe_cambiar_contrasenia: false } } }
    )

    render(
      <AuthProvider>
        <PendingProbe />
      </AuthProvider>
    )

    await waitFor(() => expect(pending()).toBe('true'))

    await user.click(screen.getByRole('button', { name: 'cambiar' }))

    await waitFor(() => expect(pending()).toBe('false'))
    expect(estado()).toBe('autenticado')
    expect(calls.at(-1)?.url).toMatch(/\/auth\/cambiar-contrasenia$/)
    expect(window.localStorage.getItem(SESSION_HINT_KEY)).toBe('1')
  })

  it('si el servidor rechaza el cambio, el indicador sigue encendido', async () => {
    const user = userEvent.setup()
    window.localStorage.setItem(SESSION_HINT_KEY, '1')
    mockApiWith(({ url }) =>
      url.endsWith('/auth/yo')
        ? { body: meBody('docente', true) }
        : {
            status: 422,
            body: { message: 'Inválido.', errors: { contrasenia_actual: ['La contraseña actual es incorrecta.'] } },
          }
    )

    render(
      <AuthProvider>
        <PendingProbe />
      </AuthProvider>
    )

    await waitFor(() => expect(pending()).toBe('true'))
    await user.click(screen.getByRole('button', { name: 'cambiar' }))

    await waitFor(() => expect(estado()).toBe('autenticado'))
    expect(pending()).toBe('true')
  })
})
