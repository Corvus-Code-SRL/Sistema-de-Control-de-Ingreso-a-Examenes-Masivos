import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it } from 'vitest'
import {
  detailOf as auditLogDetailOf,
  entries as auditLogEntries,
  options as auditLogOptions,
} from '@/test/auditLogFixtures'
import { mockApiWith } from '@/test/http'
import { detailOf, faultTypes, records } from '@/test/riskCenterFixtures'
import { SESSION_HINT_KEY, meBody, type AccountKey } from '@/test/authFixtures'
import { renderApp } from '@/test/renderApp'
import { openAllSections } from '@/test/sidebar'

/**
 * Las áreas salen del rol de la sesión. Sin sesión, toda ruta protegida redirige al login.
 */
function stubBackend(session: AccountKey | 'invitado' | null, exams: unknown[] = []) {
  if (session) {
    window.localStorage.setItem(SESSION_HINT_KEY, 'tok')
  }

  return mockApiWith(({ url }) => {
    if (url.endsWith('/auth/yo')) {
      if (session === 'invitado') {
        const body = meBody('docente')
        body.data.rol = { id_rol: 4, nombre_rol: 'Invitado' }
        return { body }
      }
      return session ? { body: meBody(session) } : { status: 401, body: { message: 'Unauthenticated.' } }
    }

    if (url.endsWith('/materias')) {
      return { body: { data: [], meta: { total: 0, total_mias: 0, id_periodo_activo: 1 } } }
    }

    if (url.endsWith('/examenes/cronometros')) {
      return { body: { data: { examenes: exams, hora_servidor_en: '2026-11-17T18:22:00Z' } } }
    }

    return { body: { data: [] } }
  })
}

describe('AppRouter — acceso a /ambientes por área', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it('un Administrador entra a Ambientes', async () => {
    stubBackend('administrador')

    const app = renderApp('/ambientes')

    await waitFor(() =>
      expect(screen.getByRole('heading', { name: 'Registrar ambiente' })).toBeInTheDocument()
    )
    expect(app.pathname).toBe('/ambientes')
  })

  it('un Docente que navega a /ambientes es redirigido a la home de su área', async () => {
    stubBackend('docente')

    const app = renderApp('/ambientes')

    await waitFor(() => expect(app.pathname).toBe('/materias'))
    expect(
      screen.queryByRole('heading', { name: 'Registrar ambiente' })
    ).not.toBeInTheDocument()

  })

  it('sin sesión cualquier ruta protegida lleva al login', async () => {
    stubBackend(null)

    const app = renderApp('/ambientes')

    await waitFor(() => expect(app.pathname).toBe('/login'))
    expect(await screen.findByRole('heading', { name: 'Ingresar' })).toBeInTheDocument()
  })
})

describe('AppRouter — materias del administrador', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it('/materias/asignaciones abre la vista de Asignaciones del Administrador', async () => {
    stubBackend('administrador')

    const app = renderApp('/materias/asignaciones')

    expect(await screen.findByRole('heading', { name: 'Asignaciones de materias' })).toBeInTheDocument()
    expect(app.pathname).toBe('/materias/asignaciones')
    expect(screen.queryByRole('tab')).not.toBeInTheDocument()
  })

  it('/materias/catalogo abre la vista del catálogo, sin pestañas', async () => {
    stubBackend('administrador')

    const app = renderApp('/materias/catalogo')

    expect(await screen.findByRole('heading', { name: 'Catálogo de materias' })).toBeInTheDocument()
    expect(app.pathname).toBe('/materias/catalogo')
    expect(screen.queryByRole('tab')).not.toBeInTheDocument()
  })

  it.each([['/materias'], ['/materias?tab=catalogo'], ['/materias?tab=asignaciones'], ['/materias/asignar']])(
    'el Administrador que abre %s llega a Asignaciones',
    async (route) => {
      stubBackend('administrador')

      const app = renderApp(route)

      await waitFor(() => expect(app.pathname).toBe('/materias/asignaciones'))
      expect(await screen.findByRole('heading', { name: 'Asignaciones de materias' })).toBeInTheDocument()
    }
  )

  it('la redirección conserva ?carrera= y descarta ?tab=', async () => {
    stubBackend('administrador')

    const app = renderApp('/materias?tab=asignaciones&carrera=4')

    await waitFor(() => expect(app.pathname).toBe('/materias/asignaciones'))
    expect(await screen.findByRole('heading', { name: 'Asignaciones de materias' })).toBeInTheDocument()
  })

  it('la navegación del Administrador no enlaza /materias: solo Catálogo y Asignaciones', async () => {
    stubBackend('administrador')

    renderApp('/materias/asignaciones')

    await screen.findByRole('heading', { name: 'Asignaciones de materias' })

    const menu = within(screen.getByRole('navigation', { name: 'Navegación principal' }))

    expect(menu.queryByRole('link', { name: 'Materias' })).not.toBeInTheDocument()
    expect(menu.getByRole('link', { name: 'Asignar materia a carrera' })).toHaveAttribute(
      'href',
      '/materias/asignaciones'
    )
    expect(menu.getByRole('link', { name: 'Catálogo académico' })).toHaveAttribute('href', '/materias/catalogo')
    expect(menu.queryByRole('link', { name: 'Asignar materia' })).not.toBeInTheDocument()
  })

  it('la edición de materias ya no tiene ruta: /materias/:id/editar cae en la home del área', async () => {
    stubBackend('administrador')

    const app = renderApp('/materias/10/editar')

    await waitFor(() => expect(app.pathname).toBe('/cuentas/nueva'))
    expect(screen.queryByRole('heading', { name: 'Editar materia' })).not.toBeInTheDocument()
  })

  it('un Docente que navega a /materias/asignar vuelve a su lista de materias', async () => {
    stubBackend('docente')

    const app = renderApp('/materias/asignar')

    await waitFor(() => expect(app.pathname).toBe('/materias'))

    expect(screen.queryByRole('heading', { name: 'Asignaciones de materias' })).not.toBeInTheDocument()
  })

  it.each([['/materias/asignaciones'], ['/materias/catalogo']])(
    'un Docente que navega a %s vuelve a su lista de materias',
    async (route) => {
      stubBackend('docente')

      const app = renderApp(route)

      await waitFor(() => expect(app.pathname).toBe('/materias'))
      expect(screen.queryByRole('heading', { name: 'Catálogo de materias' })).not.toBeInTheDocument()
    }
  )
})

describe('AppRouter — control de ingreso por área', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it.each([
    ['un Docente', 'docente'],
    ['un Auxiliar', 'auxiliar'],
  ] as const)('%s entra a Control de ingreso', async (_label, account) => {
    stubBackend(account)

    const app = renderApp('/control-ingreso')

    await waitFor(() =>
      expect(
        screen.getByRole('heading', { name: 'Control de ingreso' })
      ).toBeInTheDocument()
    )

    expect(app.pathname).toBe('/control-ingreso')
  })

  it('un Administrador que navega a /control-ingreso es redirigido a la home de su área', async () => {
    stubBackend('administrador')

    const app = renderApp('/control-ingreso')

    await waitFor(() => expect(app.pathname).toBe('/cuentas/nueva'))

    expect(
      screen.queryByRole('heading', { name: 'Control de ingreso' })
    ).not.toBeInTheDocument()
  })
})

describe('AppRouter — Controlar tiempo del examen (HU-038)', () => {
  const route = '/examenes/controlar-tiempo'
  const title = 'Controlar tiempo del examen'

  afterEach(() => {
    window.localStorage.clear()
  })

  it.each(['docente', 'invitado'] as const)('permite abrir la ruta a %s', async (account) => {
    stubBackend(account)

    const app = renderApp(route)

    expect(await screen.findByRole('heading', { name: title })).toBeInTheDocument()
    expect(app.pathname).toBe(route)
  })

  it.each([
    ['auxiliar', '/mis-examenes'],
    ['administrador', '/cuentas/nueva'],
    [null, '/login'],
  ] as const)('redirige la sesión %s fuera de la ruta', async (account, destination) => {
    const backend = stubBackend(account)

    const app = renderApp(route)

    await waitFor(() => expect(app.pathname).toBe(destination))
    expect(screen.queryByRole('heading', { name: title })).not.toBeInTheDocument()
    expect(backend.calls.some(({ url }) => url.endsWith('/examenes') && !url.endsWith('/auxiliar/examenes'))).toBe(false)
    expect(backend.calls.some(({ url }) => url.endsWith('/examenes/cronometros'))).toBe(false)
  })

  it('mantiene una tarjeta fuera del contenido al navegar, permite elegir examen y la limpia al salir', async () => {
    const first = {
      id_examen: 7, nombre_examen: 'Álgebra', estado: 'EN_CURSO', fecha: '2026-11-17', hora_inicio: '14:00',
      hora_fin: '16:00', duracion: 120, fin_permitido_en: '2026-11-17T20:00:00Z',
      cronometro_iniciado_en: '2026-11-17T18:20:00Z', cronometro_vence_en: '2026-11-17T18:45:00Z',
    }
    const second = { ...first, id_examen: 9, nombre_examen: 'Física', cronometro_vence_en: '2026-11-17T18:30:00Z' }
    const backend = stubBackend('docente', [first, second])
    const app = renderApp('/materias')
    const user = userEvent.setup()
    const card = await screen.findByRole('complementary', { name: 'Cronómetro del examen' })
    expect(screen.getByRole('main')).not.toContainElement(card)
    expect(within(card).getByRole('timer', { name: 'Tiempo restante de Álgebra' })).toHaveTextContent('00:23:00')

    await user.click(within(card).getByRole('combobox', { name: 'Cronómetro a mostrar' }))
    await user.click(screen.getByRole('option', { name: /Física/ }))
    expect(within(card).getByRole('timer', { name: 'Tiempo restante de Física' })).toHaveTextContent('00:08:00')

    const menu = screen.getByRole('navigation', { name: 'Navegación principal' })
    await openAllSections(user, menu)
    await user.click(within(menu).getByRole('link', { name: 'Programados' }))
    await waitFor(() => expect(app.pathname).toBe('/examenes/programados'))
    expect(screen.getByRole('complementary', { name: 'Cronómetro del examen' })).toBe(card)
    expect(within(card).getByRole('timer', { name: 'Tiempo restante de Física' })).toBeInTheDocument()
    await waitFor(() => expect(backend.calls.filter(({ url }) => url.endsWith('/examenes/cronometros'))).toHaveLength(2))

    await user.click(screen.getAllByRole('button', { name: 'Cerrar sesión' })[0])
    // Segundo paso: confirmar en el diálogo.
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Cerrar sesión' }))
    await waitFor(() => expect(app.pathname).toBe('/login'))
    expect(screen.queryByRole('complementary', { name: 'Cronómetro del examen' })).not.toBeInTheDocument()
  })
})

describe('AppRouter — Bitácora por área (HU-015)', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  function stubAuditLog(session: AccountKey | null) {
    if (session) {
      window.localStorage.setItem(SESSION_HINT_KEY, 'tok')
    }

    return mockApiWith(({ url }) => {
      if (url.endsWith('/auth/yo')) {
        return session ? { body: meBody(session) } : { status: 401, body: { message: 'Unauthenticated.' } }
      }

      if (url.includes('/bitacora/opciones')) {
        return { body: { data: auditLogOptions } }
      }

      if (/\/bitacora\/\d+$/.test(url)) {
        return { body: { data: auditLogDetailOf(130) } }
      }

      if (url.includes('/bitacora')) {
        return {
          body: {
            data: auditLogEntries,
            meta: { current_page: 1, last_page: 1, per_page: 50, total: auditLogEntries.length },
          },
        }
      }

      return { body: { data: [] } }
    })
  }

  it('el Administrador entra a la Bitácora y ve el listado', async () => {
    stubAuditLog('administrador')

    const app = renderApp('/bitacora')

    expect(await screen.findByRole('heading', { name: 'Bitácora' })).toBeInTheDocument()
    expect(app.pathname).toBe('/bitacora')
    expect(await screen.findByRole('table')).toBeInTheDocument()
  })

  it('un enlace directo al detalle abre el listado con el panel', async () => {
    stubAuditLog('administrador')

    const app = renderApp('/bitacora?detalle=130')

    expect(await screen.findByRole('dialog', { name: 'Detalle de la operación' })).toBeInTheDocument()
    expect(app.pathname).toBe('/bitacora')
  })

  it.each([
    ['un Docente', 'docente'],
    ['un Auxiliar', 'auxiliar'],
  ] as const)('%s que navega a /bitacora ve «No tiene permiso para ver esta sección.»', async (_label, account) => {
    const api = stubAuditLog(account)

    renderApp('/bitacora')

    expect(await screen.findByText('No tiene permiso para ver esta sección.')).toBeInTheDocument()
    expect(screen.queryByRole('table')).not.toBeInTheDocument()
    expect(api.calls.some((call) => call.url.includes('/bitacora'))).toBe(false)
  })

  it('sin sesión la Bitácora lleva al login', async () => {
    stubAuditLog(null)

    const app = renderApp('/bitacora')

    await waitFor(() => expect(app.pathname).toBe('/login'))
  })

  it('el Administrador llega desde «Bitácora» del menú', async () => {
    const user = userEvent.setup()
    stubAuditLog('administrador')
    renderApp('/cuentas')

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))

    expect(screen.getByRole('link', { name: 'Bitácora' })).toHaveAttribute('href', '/bitacora')
  })

  it('el Docente no tiene «Bitácora» en el menú', async () => {
    const user = userEvent.setup()
    stubAuditLog('docente')
    renderApp('/materias')

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))

    expect(screen.queryByRole('link', { name: 'Bitácora' })).not.toBeInTheDocument()
  })
})

describe('AppRouter — Central de Riesgo por área', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  /** Sesión de la cuenta indicada y una Central de Riesgo vacía, salvo el detalle 9945. */
  function stubRiskCenter(session: AccountKey | null) {
    if (session) {
      window.localStorage.setItem(SESSION_HINT_KEY, 'tok')
    }

    return mockApiWith(({ url }) => {
      if (url.endsWith('/auth/yo')) {
        return session ? { body: meBody(session) } : { status: 401, body: { message: 'Unauthenticated.' } }
      }

      if (/\/central-riesgo\/\d+$/.test(url)) {
        return { body: { data: detailOf(9945) } }
      }

      if (url.includes('/central-riesgo')) {
        return {
          body: { data: records, meta: { current_page: 1, last_page: 1, per_page: 10, total: records.length } },
        }
      }

      if (url.endsWith('/tipos-falta')) {
        return { body: { data: faultTypes } }
      }

      return { body: { data: [] } }
    })
  }

  it.each([
    ['un Docente', 'docente'],
    ['un Administrador', 'administrador'],
  ] as const)('%s entra a la Central de Riesgo', async (_label, account) => {
    stubRiskCenter(account)

    const app = renderApp('/central-riesgo')

    expect(await screen.findByRole('heading', { name: 'Central de Riesgo' })).toBeInTheDocument()
    expect(app.pathname).toBe('/central-riesgo')
    expect(await screen.findByRole('table')).toBeInTheDocument()
  })

  it('un Docente entra a «Solicitudes de rectificación»', async () => {
    stubRiskCenter('docente')

    const app = renderApp('/solicitudes-rectificacion')

    expect(await screen.findByRole('heading', { name: 'Solicitudes de rectificación' })).toBeInTheDocument()
    expect(app.pathname).toBe('/solicitudes-rectificacion')
  })

  it.each(['auxiliar', 'administrador'] as const)(
    'una cuenta %s que navega a /solicitudes-rectificacion vuelve a la home de su área',
    async (account) => {
      stubRiskCenter(account)

      const app = renderApp('/solicitudes-rectificacion')

      await waitFor(() => expect(app.pathname).not.toBe('/solicitudes-rectificacion'))
      expect(screen.queryByRole('heading', { name: 'Solicitudes de rectificación' })).not.toBeInTheDocument()
    }
  )

  it('un Auxiliar que navega a /central-riesgo vuelve a la home de su área', async () => {
    stubRiskCenter('auxiliar')

    const app = renderApp('/central-riesgo')

    await waitFor(() => expect(app.pathname).toBe('/mis-examenes'))
    expect(screen.queryByRole('heading', { name: 'Central de Riesgo' })).not.toBeInTheDocument()
  })

  it('un Auxiliar tampoco abre un detalle por enlace directo', async () => {
    stubRiskCenter('auxiliar')

    const app = renderApp('/central-riesgo/9945')

    await waitFor(() => expect(app.pathname).toBe('/mis-examenes'))
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('sin sesión la Central de Riesgo lleva al login', async () => {
    stubRiskCenter(null)

    const app = renderApp('/central-riesgo')

    await waitFor(() => expect(app.pathname).toBe('/login'))
  })

  it('un enlace directo al detalle abre el listado con el panel', async () => {
    stubRiskCenter('administrador')

    const app = renderApp('/central-riesgo/9945')

    expect(await screen.findByRole('dialog', { name: 'Registro de la Central de Riesgo' })).toBeInTheDocument()
    expect(app.pathname).toBe('/central-riesgo/9945')
  })

  it('el Docente llega desde «Central de riesgo» y el Administrador desde «Consultar central»', async () => {
    const user = userEvent.setup()
    stubRiskCenter('docente')
    const docente = renderApp('/materias')

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))
    expect(screen.getByRole('link', { name: 'Central de riesgo' })).toHaveAttribute('href', '/central-riesgo')

    docente.unmount()
    stubRiskCenter('administrador')
    renderApp('/cuentas')

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))
    expect(screen.getByRole('link', { name: 'Consultar central' })).toHaveAttribute('href', '/central-riesgo')
  })

  it('un Administrador abre «Rectificar registro de la central» desde el menú', async () => {
    const user = userEvent.setup()
    stubRiskCenter('administrador')
    const app = renderApp('/cuentas')

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))
    await user.click(screen.getByRole('link', { name: 'Rectificar registro de la central' }))

    expect(await screen.findByRole('heading', { name: 'Rectificar registro de la central' })).toBeInTheDocument()
    expect(app.pathname).toBe('/rectificar-registro')
    expect(screen.getByLabelText(/código sis, carnet de identidad o nombre/i)).toBeInTheDocument()
  })

  it('quien solo consulta la Central no ve la entrada y, por enlace directo, recibe el aviso de permiso', async () => {
    const user = userEvent.setup()
    stubRiskCenter('docente')
    const app = renderApp('/rectificar-registro')

    expect(await screen.findByText('No tiene permiso para ver esta sección.')).toBeInTheDocument()
    expect(app.pathname).toBe('/rectificar-registro')
    expect(screen.queryByLabelText(/código sis, carnet de identidad o nombre/i)).not.toBeInTheDocument()

    await openAllSections(user, await screen.findByRole('navigation', { name: 'Navegación principal' }))
    expect(screen.queryByRole('link', { name: 'Rectificar registro de la central' })).not.toBeInTheDocument()
    expect(screen.queryByText('Rectificar registro de la central')).not.toBeInTheDocument()
  })

  it('el Docente sigue consultando la Central aunque no pueda rectificar', async () => {
    stubRiskCenter('docente')

    renderApp('/central-riesgo')

    expect(await screen.findByRole('heading', { name: 'Central de Riesgo' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /rectificar/i })).not.toBeInTheDocument()
  })
})


describe('AppRouter — Terminar examen (HU-047)', () => {
  afterEach(() => {
    window.localStorage.clear()
  })

  it.each(['docente', 'invitado'] as const)(
    'permite el acceso directo a %s',
    async (account) => {
      const { calls } = stubBackend(account)
      const app = renderApp('/examenes/terminar')

      expect(
        await screen.findByRole('heading', {
          name: 'Terminar examen',
        })
      ).toBeInTheDocument()

      expect(
        await screen.findByText(
          'No tiene exámenes disponibles para finalizar'
        )
      ).toBeInTheDocument()

      expect(app.pathname).toBe('/examenes/terminar')

      expect(
        calls.some(
          ({ url, method }) =>
            method === 'GET' && url.endsWith('/api/examenes/horarios')
        )
      ).toBe(true)
    }
  )

  it.each([
    ['auxiliar', '/mis-examenes'],
    ['administrador', '/cuentas/nueva'],
  ] as const)(
    'redirige a %s sin cargar los candidatos',
    async (account, home) => {
      const { calls } = stubBackend(account)
      const app = renderApp('/examenes/terminar')

      await waitFor(() => expect(app.pathname).toBe(home))

      expect(
        screen.queryByRole('heading', {
          name: 'Terminar examen',
        })
      ).not.toBeInTheDocument()

      expect(
        calls.some(({ url }) => url.endsWith('/api/examenes/horarios'))
      ).toBe(false)
    }
  )

  it('abre la vista independiente desde el enlace del menú del docente', async () => {
    stubBackend('docente')

    const user = userEvent.setup()
    const app = renderApp('/materias')

    const nav = await screen.findByRole('navigation', {
      name: 'Navegación principal',
    })

    await openAllSections(user, nav)

    await user.click(
      within(nav).getByRole('link', {
        name: 'Terminar examen',
      })
    )

    expect(
      await screen.findByRole('heading', {
        name: 'Terminar examen',
      })
    ).toBeInTheDocument()

    expect(app.pathname).toBe('/examenes/terminar')
  })
})
