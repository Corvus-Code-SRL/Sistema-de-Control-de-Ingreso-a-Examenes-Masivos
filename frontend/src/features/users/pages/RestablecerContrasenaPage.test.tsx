import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { RestablecerContrasenaPage } from './RestablecerContrasenaPage'
import {
  DISABLED_ACCOUNT_RESET_MESSAGE,
  OWN_ACCOUNT_RESET_MESSAGE,
  TEMPORARY_ACCOUNT_RESET_MESSAGE,
} from '../lib/passwordReset'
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
  cod_sis: '10398',
  nombre_completo: 'Óscar Villarroel Gutiérrez',
  nombre: 'Óscar',
  apellido_paterno: 'Villarroel',
  apellido_materno: 'Gutiérrez',
  estado: 'INACTIVO',
})

const RESET_URL = /\/usuarios\/[0-9a-f-]{36}\/restablecer-contrasenia$/
const isReset = (request: RecordedRequest) => RESET_URL.test(request.url)

const TEMPORARY_PASSWORD = 'K7mPq2XtRa'

type ResetReply = { status?: number; body?: unknown }

function stubBackend(listing: (request: RecordedRequest) => unknown, reset: ResetReply = {}) {
  return mockApiWith((request) => {
    if (userMatchers.roles(request.url)) return { body: { data: roles } }
    if (isReset(request)) {
      return {
        status: reset.status ?? 200,
        body: reset.body ?? {
          data: {
            id_usuario: teacher.id_usuario,
            nombre_completo: teacher.nombre_completo,
            cod_sis: teacher.cod_sis,
            contrasenia: TEMPORARY_PASSWORD,
          },
        },
      }
    }
    if (userMatchers.accounts(request.url)) return { body: listing(request) }

    return undefined
  })
}

async function renderPage() {
  renderWithRouter(<RestablecerContrasenaPage />, { route: '/cuentas/contrasenas' })
  await screen.findByRole('table')
}

const table = () => within(screen.getByRole('table'))

const resetButton = (name: string) => table().getByRole('button', { name: `Restablecer contraseña de ${name}` })

const RESET_BUTTON = 'Restablecer contraseña de Pablo Careaga Rojas'

describe('RestablecerContrasenaPage', () => {
  it('es una pantalla propia con el listado de cuentas', async () => {
    stubBackend(() => accountsResponse([teacher]))

    await renderPage()

    expect(screen.getByRole('heading', { level: 1, name: 'Restablecer contraseña' })).toBeInTheDocument()
    expect(table().getByText(teacher.cod_sis)).toBeInTheDocument()
    expect(table().queryByRole('button', { name: /Deshabilitar|Modificar rol|Asignar rol/ })).not.toBeInTheDocument()
  })

  it('solo habilita el botón en cuentas activas de otras personas', async () => {
    stubBackend(() => accountsResponse([teacher, disabledTeacher, administrator, temporaryAssistant]))

    await renderPage()

    expect(resetButton(teacher.nombre_completo)).toBeEnabled()

    for (const account of [disabledTeacher, administrator, temporaryAssistant]) {
      expect(resetButton(account.nombre_completo)).toBeDisabled()
    }

    expect(table().getByText(DISABLED_ACCOUNT_RESET_MESSAGE)).toBeInTheDocument()
    expect(table().getByText(OWN_ACCOUNT_RESET_MESSAGE)).toBeInTheDocument()
    expect(table().getByText(TEMPORARY_ACCOUNT_RESET_MESSAGE)).toBeInTheDocument()
  })

  it('pide confirmar y solo entonces restablece y muestra la contraseña temporal', async () => {
    const backend = stubBackend(() => accountsResponse([teacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: RESET_BUTTON }))

    const confirmation = await screen.findByRole('alertdialog')

    expect(within(confirmation).getByText('¿Restablecer la contraseña de Pablo Careaga Rojas?')).toBeInTheDocument()
    expect(backend.calls.some(isReset)).toBe(false)

    await user.click(within(confirmation).getByRole('button', { name: 'Restablecer contraseña' }))

    await waitFor(() => expect(backend.calls.some(isReset)).toBe(true))
    const reset = backend.calls.find(isReset)

    expect(reset?.method).toBe('POST')
    expect(reset?.url).toMatch(new RegExp(`/usuarios/${teacher.id_usuario}/restablecer-contrasenia$`))

    const result = await screen.findByRole('dialog')

    expect(within(result).getByText('Contraseña restablecida')).toBeInTheDocument()
    expect(within(result).getByText(TEMPORARY_PASSWORD)).toBeInTheDocument()
    expect(within(result).getByText(teacher.cod_sis)).toBeInTheDocument()
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()

    await user.click(within(result).getByRole('button', { name: 'Listo' }))

    await waitFor(() => expect(screen.queryByText(TEMPORARY_PASSWORD)).not.toBeInTheDocument())
  })

  it('la contraseña temporal solo se cierra con «Listo»: ni con Esc ni con un clic fuera', async () => {
    stubBackend(() => accountsResponse([teacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: RESET_BUTTON }))
    const confirmation = await screen.findByRole('alertdialog')
    await user.click(within(confirmation).getByRole('button', { name: 'Restablecer contraseña' }))
    const result = await screen.findByRole('dialog')

    await user.keyboard('{Escape}')

    expect(screen.getByText(TEMPORARY_PASSWORD)).toBeInTheDocument()

    const overlay = document.querySelector('[data-slot="dialog-overlay"]')
    expect(overlay).not.toBeNull()
    await user.click(overlay as Element)

    expect(screen.getByText(TEMPORARY_PASSWORD)).toBeInTheDocument()
    expect(within(result).queryByRole('button', { name: 'Close' })).not.toBeInTheDocument()

    await user.click(within(result).getByRole('button', { name: 'Listo' }))

    await waitFor(() => expect(screen.queryByText(TEMPORARY_PASSWORD)).not.toBeInTheDocument())
  })

  it('cancelar la confirmación no envía nada', async () => {
    const backend = stubBackend(() => accountsResponse([teacher]))
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: RESET_BUTTON }))
    await user.click(await screen.findByRole('button', { name: 'Cancelar' }))

    expect(backend.calls.some(isReset)).toBe(false)
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
  })

  it('un rechazo del servidor se muestra en la confirmación y no la cierra', async () => {
    stubBackend(() => accountsResponse([teacher]), {
      status: 409,
      body: { message: 'La cuenta está deshabilitada. Habilítela antes de restablecer su contraseña.' },
    })
    const user = userEvent.setup()

    await renderPage()
    await user.click(table().getByRole('button', { name: RESET_BUTTON }))
    const confirmation = await screen.findByRole('alertdialog')
    await user.click(within(confirmation).getByRole('button', { name: 'Restablecer contraseña' }))

    expect(await within(confirmation).findByRole('alert')).toHaveTextContent('Habilítela antes de restablecer')
    expect(screen.getByRole('alertdialog')).toBeInTheDocument()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })
})
