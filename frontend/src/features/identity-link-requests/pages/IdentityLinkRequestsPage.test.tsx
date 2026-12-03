import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import type { RosterLinkSummary, RosterStudentLink } from '../types/identityLinkRequest.types'
import { IDENTITY_LINK_REQUESTS_PATH, IdentityLinkRequestsPage } from './IdentityLinkRequestsPage'

const GROUPS = { data: [{ id_grupo: 11, label: 'Cálculo I · G2', num_grupo: '2' }] }

function student(id: number, estado: RosterStudentLink['estado'], extra: Partial<RosterStudentLink> = {}): RosterStudentLink {
  return {
    id_estudiante: id,
    cod_sis: `20224001${id}`,
    nombre_completo: `Estudiante ${id}`,
    correo_destino: `20224001${id}@est.umss.edu`,
    estado,
    registrado_en: null,
    fecha_envio: null,
    vence_en: null,
    enlace_vencido: false,
    solicitado_por_otro: false,
    ...extra,
  }
}

function summary(estudiantes: RosterStudentLink[]): { data: RosterLinkSummary } {
  const count = (estado: RosterStudentLink['estado']) => estudiantes.filter((item) => item.estado === estado).length

  return {
    data: {
      id_grupo: 11,
      periodo: '2/2026',
      vigencia_dias: 7,
      totales: {
        nomina: estudiantes.length,
        REGISTRADO: count('REGISTRADO'),
        ENLACE_VIGENTE: count('ENLACE_VIGENTE'),
        EN_COLA: count('EN_COLA'),
        PENDIENTE: count('PENDIENTE'),
        ERROR_ENVIO: count('ERROR_ENVIO'),
        REQUIERE_REVISION: count('REQUIERE_REVISION'),
        a_enviar: count('PENDIENTE'),
        a_reintentar: count('ERROR_ENVIO') + count('REQUIERE_REVISION'),
      },
      estudiantes,
    },
  }
}

const MIXED = [
  student(1, 'REGISTRADO', { registrado_en: '2026-11-25T15:00:00Z' }),
  student(2, 'ENLACE_VIGENTE', { vence_en: '2026-12-03T15:00:00Z', solicitado_por_otro: true }),
  student(3, 'PENDIENTE'),
  student(4, 'PENDIENTE', { enlace_vencido: true, vence_en: '2026-11-26T15:00:00Z' }),
  student(5, 'ERROR_ENVIO', { fecha_envio: '2026-11-27T15:00:00Z' }),
]

function renderPage(route = `${IDENTITY_LINK_REQUESTS_PATH}?grupo=11`) {
  return renderWithRouter(<IdentityLinkRequestsPage />, { route, path: IDENTITY_LINK_REQUESTS_PATH })
}

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
})

describe('IdentityLinkRequestsPage', () => {
  it('CA-1 · CA-2: muestra el resumen y el correo de destino, sin CI ni enlaces', async () => {
    mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })

    renderPage()

    expect(await screen.findByText('202240013@est.umss.edu')).toBeInTheDocument()
    const stats = screen.getByRole('region', { name: 'Resumen de la nómina' })
    expect(within(stats).getByText('En la nómina').previousSibling).toHaveTextContent('5')
    expect(screen.getByText('Registró el 25/11')).toBeInTheDocument()
    expect(screen.getByText('Vence el 03/12 · lo pidió otro docente')).toBeInTheDocument()
    expect(screen.getByText('Su enlace venció el 26/11 sin registrarse')).toBeInTheDocument()
    expect(screen.getByText('El correo no se pudo enviar el 27/11')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Enviar enlaces (3)' })).toBeEnabled()
    expect(document.body.textContent).not.toMatch(/registro-identidad\/|token/i)
  })

  it('un solo grupo se elige solo', async () => {
    const { calls } = mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })

    renderPage(IDENTITY_LINK_REQUESTS_PATH)

    expect(await screen.findByText('Estudiante 3')).toBeInTheDocument()
    expect(calls.some((call) => call.url.includes('/grupos/11/registro-identidad'))).toBe(true)
  })

  it('«Seleccione un grupo» quita el grupo elegido', async () => {
    mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: { data: [...GROUPS.data, { id_grupo: 12, label: 'Cálculo I · G3', num_grupo: '3' }] } }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })
    const user = userEvent.setup()
    renderPage()
    await screen.findByText('Estudiante 3')

    await user.click(screen.getByRole('combobox', { name: 'Grupo-materia' }))
    await user.click(screen.getByRole('option', { name: 'Seleccione un grupo' }))

    expect(screen.getByRole('combobox', { name: 'Grupo-materia' })).toHaveTextContent('Seleccione un grupo')
  })

  it('sin grupo no queda el resumen anterior ni se pueden enviar enlaces hasta elegir otro', async () => {
    const { calls } = mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: { data: [...GROUPS.data, { id_grupo: 12, label: 'Cálculo I · G3', num_grupo: '3' }] } }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })
    const user = userEvent.setup()
    renderPage()
    await screen.findByRole('button', { name: 'Enviar enlaces (3)' })
    const picker = screen.getByRole('combobox', { name: 'Grupo-materia' })

    await user.click(picker)
    await user.click(screen.getByRole('option', { name: 'Seleccione un grupo' }))

    expect(screen.queryByRole('region', { name: 'Resumen de la nómina' })).not.toBeInTheDocument()
    expect(screen.queryByText('Estudiante 3')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Enviar enlaces/ })).not.toBeInTheDocument()
    expect(calls.some((call) => call.method !== 'GET')).toBe(false)

    await user.click(picker)
    await user.click(screen.getByRole('option', { name: 'Cálculo I · G2' }))

    expect(await screen.findByRole('button', { name: 'Enviar enlaces (3)' })).toBeEnabled()
  })

  it('filtra por estado', async () => {
    mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'Registrado 1' }))

    expect(screen.getByText('Estudiante 1')).toBeInTheDocument()
    expect(screen.queryByText('Estudiante 3')).not.toBeInTheDocument()
  })

  it('CA-3 · CA-4: pide confirmación con lo que se envía y se omite; cancelar no envía nada', async () => {
    const { calls } = mockApiWith(({ url, method }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (method === 'GET' && url.includes('/grupos/11/registro-identidad')) return { body: summary(MIXED) }

      return undefined
    })
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'Enviar enlaces (3)' }))

    const dialog = await screen.findByRole('alertdialog', { name: '¿Enviar 3 enlaces de registro?' })
    expect(within(dialog).getByText('Pendientes · se envían').nextSibling).toHaveTextContent('2')
    expect(within(dialog).getByText('Con error o en revisión · se reenvían').nextSibling).toHaveTextContent('1')
    expect(within(dialog).getByText('Ya registrados · se omiten').nextSibling).toHaveTextContent('1')
    expect(within(dialog).getByText('Con enlace vigente o en cola · se omiten').nextSibling).toHaveTextContent('1')

    await user.click(within(dialog).getByRole('button', { name: 'Cancelar' }))

    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0)
  })

  it('CA-8: al confirmar quedan en cola y la vista lo muestra', async () => {
    let sent = false
    const queued = MIXED.map((item) =>
      ['PENDIENTE', 'ERROR_ENVIO'].includes(item.estado) ? { ...item, estado: 'EN_COLA' as const } : item
    )
    const { calls } = mockApiWith(({ url, method }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (method === 'POST' && url.includes('/grupos/11/registro-identidad/enlaces')) {
        sent = true

        return {
          status: 201,
          body: { data: { encolados: 2, reintentos: 1, omitidos_registrados: 1, omitidos_vigentes: 1, ya_en_cola: 0 } },
        }
      }
      if (url.includes('/grupos/11/registro-identidad')) return { body: summary(sent ? queued : MIXED) }

      return undefined
    })
    const user = userEvent.setup()
    renderPage()

    await user.click(await screen.findByRole('button', { name: 'Enviar enlaces (3)' }))
    await user.click(await screen.findByRole('button', { name: 'Enviar 3 enlaces' }))

    expect(await screen.findByText('3 enlaces en cola')).toBeInTheDocument()
    await waitFor(() => expect(screen.getAllByText('Saldrá en los próximos minutos')).toHaveLength(3))
    expect(screen.getByRole('button', { name: 'Enviar enlaces (0)' })).toBeDisabled()
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(1)
  })

  it('CA-6: una nómina ajena muestra el rechazo del servidor', async () => {
    mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (url.includes('/grupos/99/registro-identidad')) {
        return { status: 403, body: { message: 'No tiene permiso sobre esta nómina.' } }
      }

      return undefined
    })

    renderPage(`${IDENTITY_LINK_REQUESTS_PATH}?grupo=99`)

    expect(await screen.findByText(/No tiene permiso/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Enviar enlaces/ })).not.toBeInTheDocument()
  })

  it('sin pendientes el botón queda deshabilitado', async () => {
    mockApiWith(({ url }) => {
      if (url.includes('/registro-previo/grupos')) return { body: GROUPS }
      if (url.includes('/grupos/11/registro-identidad')) {
        return { body: summary([student(1, 'REGISTRADO'), student(2, 'ENLACE_VIGENTE')]) }
      }

      return undefined
    })

    renderPage()

    expect(await screen.findByRole('button', { name: 'Enviar enlaces (0)' })).toBeDisabled()
  })
})
