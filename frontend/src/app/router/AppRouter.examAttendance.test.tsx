import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it } from 'vitest'
import { EXAM_ATTENDANCE_CATALOG_PATH } from '@/features/exams'
import { TOKEN_STORAGE_KEY, meBody, type AccountKey } from '@/test/authFixtures'
import { mockApiWith } from '@/test/http'
import { renderApp } from '@/test/renderApp'

const catalogPath = EXAM_ATTENDANCE_CATALOG_PATH
const detailPath = '/examenes/8/seguimiento-ingreso'
const exam = {
  id_examen: 8,
  nombre_examen: 'Parcial de Álgebra',
  estado: 'EN_CURSO',
  ingreso_abierto_en: '2026-10-29T09:30:00-04:00',
  materia: null,
  fecha: '2026-10-29',
  hora_inicio: '10:00',
  hora_fin: '12:00',
  grupos: [],
  ambientes: [],
}

function stubSession(account: AccountKey | 'invitado' | null) {
  if (account) window.localStorage.setItem(TOKEN_STORAGE_KEY, 'tok')

  return mockApiWith(({ url }) => {
    const path = new URL(url).pathname
    if (path.endsWith('/auth/yo')) {
      if (!account) return { status: 401, body: { message: 'Sin sesión' } }
      const body = meBody(account === 'invitado' ? 'docente' : account)
      if (account === 'invitado') body.data.rol = { id_rol: 4, nombre_rol: 'Invitado' }
      return { body }
    }
    if (path.endsWith(catalogPath)) return { body: { data: [exam] } }
    if (path.endsWith(detailPath)) return { status: 403, body: { message: 'Sin autorización para este examen' } }
    if (path.endsWith('/examenes/cronometros')) return { status: 503, body: { message: 'Cronómetro no disponible' } }
    return { body: { data: [] } }
  })
}

describe('AppRouter — seguimiento de ingreso HU-066', () => {
  afterEach(() => window.localStorage.clear())

  it.each(['docente', 'auxiliar', 'temporal'] as const)('%s accede a ambas rutas y ve el menú en el orden acordado', async (account) => {
    stubSession(account)
    const app = renderApp(catalogPath)
    const consult = await screen.findByRole('link', { name: 'Consultar seguimiento de Parcial de Álgebra' })
    const sidebar = within(screen.getByRole('navigation', { name: 'Navegación principal' }))
    const link = sidebar.getByRole('link', { name: 'Seguimiento de ingreso' })
    const links = sidebar.getAllByRole('link')
    expect(links[links.indexOf(link) - 1]).toHaveTextContent('Control de ingreso')
    expect(link).toHaveAttribute('href', catalogPath)

    await userEvent.click(consult)
    expect(await screen.findByRole('alert')).toHaveTextContent('Sin autorización para este examen')
    expect(app.pathname).toBe(detailPath)
    expect(link).toHaveAttribute('aria-current', 'page')
  })

  it.each([catalogPath, detailPath])('bloquea al Invitado en %s antes de consultar la API', async (path) => {
    const { calls } = stubSession('invitado')
    const app = renderApp(path)

    expect(await screen.findByRole('alert')).toHaveTextContent('No tiene permiso para ver esta sección.')
    expect(app.pathname).toBe(path)
    const sidebar = within(screen.getByRole('navigation', { name: 'Navegación principal' }))
    expect(sidebar.queryByRole('link', { name: 'Seguimiento de ingreso' })).toBeNull()
    expect(calls.some(({ url }) => url.includes('/seguimiento-ingreso'))).toBe(false)
  })

  it('redirige una visita sin sesión al login', async () => {
    stubSession(null)
    const app = renderApp(detailPath)
    await waitFor(() => expect(app.pathname).toBe('/login'))
  })

  it('el área de administración no abre el seguimiento ni consulta su API', async () => {
    const { calls } = stubSession('administrador')
    const app = renderApp(detailPath)
    await waitFor(() => expect(app.pathname).toBe('/cuentas/nueva'))
    expect(calls.some(({ url }) => url.includes('/seguimiento-ingreso'))).toBe(false)
  })
})
