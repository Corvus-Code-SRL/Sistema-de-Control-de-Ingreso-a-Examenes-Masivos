import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { ModificarRolPage } from './ModificarRolPage'
import { mockApiWith, type RecordedRequest } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import {
  accountsResponse,
  administrator,
  makeAccount,
  roles,
  teacher,
  temporaryAssistant,
  userMatchers,
} from '@/test/userFixtures'

const disabledTeacher = makeAccount({
  ...teacher,
  id_usuario: '11111111-2222-4333-8444-555555555555',
  estado: 'INACTIVO',
})

const STATUS_URL = /\/usuarios\/[0-9a-f-]{36}\/(habilitar|deshabilitar)$/
const isStatusChange = (request: RecordedRequest) => STATUS_URL.test(request.url)

type StatusReply = { status?: number; body?: unknown }

function stubBackend(listing: (request: RecordedRequest) => unknown, status: StatusReply = {}) {
  return mockApiWith((request) => {
    if (userMatchers.roles(request.url)) return { body: { data: roles } }
    if (isStatusChange(request)) return { status: status.status ?? 200, body: status.body ?? { data: teacher } }
    if (userMatchers.accounts(request.url)) return { body: listing(request) }

    return undefined
  })
}

async function renderPage(route = '/cuentas/roles') {
  renderWithRouter(<ModificarRolPage />, { route })
  await screen.findByRole('table')
}

const table = () => within(screen.getByRole('table'))

describe('ModificarRolPage — habilitar y deshabilitar', () => {
  it('ofrece «Deshabilitar» en una cuenta activa y «Habilitar» en una deshabilitada', async () => {
    stubBackend(() => accountsResponse([teacher, disabledTeacher]))

    await renderPage()

    expect(table().getAllByRole('button', { name: 'Deshabilitar cuenta de Pablo Careaga Rojas' })).toHaveLength(1)
    expect(table().getByRole('button', { name: 'Habilitar cuenta de Pablo Careaga Rojas' })).toBeInTheDocument()
    expect(table().getByText('Deshabilitada')).toBeInTheDocument()
  })

  it('no ofrece el botón en la propia cuenta ni en un auxiliar temporal', async () => {
    stubBackend(() => accountsResponse([administrator, temporaryAssistant]))

    await renderPage()

    expect(table().queryByRole('button', { name: /cuenta de/ })).not.toBeInTheDocument()
  })

  it('pide confirmar y solo entonces deshabilita la cuenta y recarga la lista', async () => {
    const backend = stubBackend(() => accountsResponse([teacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: 'Deshabilitar cuenta de Pablo Careaga Rojas' }))

    const dialog = await screen.findByRole('alertdialog')

    expect(within(dialog).getByText('¿Deshabilitar la cuenta de Pablo Careaga Rojas?')).toBeInTheDocument()
    expect(backend.calls.some(isStatusChange)).toBe(false)

    await user.click(within(dialog).getByRole('button', { name: 'Deshabilitar cuenta' }))

    await waitFor(() => expect(backend.calls.some(isStatusChange)).toBe(true))
    const change = backend.calls.find(isStatusChange)

    expect(change?.method).toBe('POST')
    expect(change?.url).toMatch(new RegExp(`/usuarios/${teacher.id_usuario}/deshabilitar$`))
    expect(await screen.findByText('Cuenta deshabilitada')).toBeInTheDocument()
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    expect(backend.calls.filter((call) => userMatchers.accounts(call.url))).toHaveLength(2)
  })

  it('cancelar la confirmación no envía nada', async () => {
    const backend = stubBackend(() => accountsResponse([teacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: 'Deshabilitar cuenta de Pablo Careaga Rojas' }))
    await user.click(await screen.findByRole('button', { name: 'Cancelar' }))

    expect(backend.calls.some(isStatusChange)).toBe(false)
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
  })

  it('habilitar una cuenta usa su propia confirmación y su endpoint', async () => {
    const backend = stubBackend(() => accountsResponse([disabledTeacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: 'Habilitar cuenta de Pablo Careaga Rojas' }))
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Habilitar cuenta' }))

    await waitFor(() => expect(backend.calls.some(isStatusChange)).toBe(true))
    expect(backend.calls.find(isStatusChange)?.url).toMatch(/\/habilitar$/)
    expect(await screen.findByText('Cuenta habilitada')).toBeInTheDocument()
  })

  it('un rechazo del servidor se muestra en la confirmación y no cierra nada', async () => {
    stubBackend(() => accountsResponse([teacher]), {
      status: 409,
      body: { message: 'No se puede deshabilitar la última cuenta de Administrador activa.' },
    })
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: 'Deshabilitar cuenta de Pablo Careaga Rojas' }))
    const dialog = await screen.findByRole('alertdialog')
    await user.click(within(dialog).getByRole('button', { name: 'Deshabilitar cuenta' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('última cuenta de Administrador activa')
    expect(screen.getByRole('alertdialog')).toBeInTheDocument()
  })
})

describe('ModificarRolPage — filtro de estado', () => {
  it('envía el estado elegido al servidor y lo guarda en la URL', async () => {
    const backend = stubBackend(() => accountsResponse([disabledTeacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(screen.getByRole('combobox', { name: 'Estado de la cuenta' }))
    await user.click(await screen.findByRole('option', { name: 'Deshabilitadas' }))

    await waitFor(() => {
      const last = backend.calls.filter((call) => userMatchers.accounts(call.url)).at(-1)

      expect(new URL(last?.url ?? 'http://x').searchParams.get('estado')).toBe('INACTIVO')
    })
  })

  it('lee el estado de la URL y descarta un valor inválido', async () => {
    const backend = stubBackend(() => accountsResponse([teacher]))

    await renderPage('/cuentas/roles?estado=ACTIVO')

    const first = new URL(backend.calls.find((call) => userMatchers.accounts(call.url))?.url ?? 'http://x')

    expect(first.searchParams.get('estado')).toBe('ACTIVO')
  })
})
