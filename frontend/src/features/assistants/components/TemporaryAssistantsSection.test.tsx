import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-client'
import { temporaryAssistantService } from '../services/temporaryAssistantService'
import type {
  GeneratedCredentials,
  TemporaryAssistant,
  TemporaryAssistantsData,
} from '../types/temporaryAssistant.types'
import { TemporaryAssistantsSection } from './TemporaryAssistantsSection'

vi.mock('../services/temporaryAssistantService', () => ({
  temporaryAssistantService: {
    list: vi.fn(),
    create: vi.fn(),
    regeneratePassword: vi.fn(),
    deactivate: vi.fn(),
  },
}))

const list = vi.mocked(temporaryAssistantService.list)
const create = vi.mocked(temporaryAssistantService.create)
const regeneratePassword = vi.mocked(temporaryAssistantService.regeneratePassword)
const deactivate = vi.mocked(temporaryAssistantService.deactivate)

const EXAM_ID = 9
const PASSWORD_NOTICE = 'Guarde esta contraseña: no se volverá a mostrar.'

const roomA = { id_ambiente: 1, nro_aula: '691A', capacidad: 40 }
const roomB = { id_ambiente: 2, nro_aula: '691B', capacidad: 40 }

function assistant(overrides: Partial<TemporaryAssistant> = {}): TemporaryAssistant {
  return {
    id_usuario: '00000000-0000-4000-8000-000000000101',
    nombre_completo: 'Marta Quispe',
    cod_sis: 'TMP4821',
    ambiente: roomA,
    vence_en: '2026-12-01T23:59:59-04:00',
    estado: 'ACTIVO',
    motivo_fin: null,
    motivo_fin_etiqueta: null,
    ...overrides,
  }
}

function data(overrides: Partial<TemporaryAssistantsData> = {}): TemporaryAssistantsData {
  return {
    estado: 'PROGRAMADO',
    nombre_examen: 'Parcial de Cálculo I',
    editable: true,
    ambientes: [roomA, roomB],
    auxiliares: [],
    ...overrides,
  }
}

const credentials: GeneratedCredentials = {
  id_usuario: '00000000-0000-4000-8000-000000000102',
  nombre_completo: 'Rosa María Aguilar Peña',
  cod_sis: 'TMP4999',
  id_ambiente: 1,
  contrasenia: 'Xk3pQ7mNd2',
}

async function renderSection(response: TemporaryAssistantsData = data()) {
  list.mockResolvedValue(response)
  render(<TemporaryAssistantsSection examId={EXAM_ID} />)
  await screen.findByRole('heading', { name: 'Auxiliares temporales' })
  await waitFor(() => expect(list).toHaveBeenCalled())
}

async function fillForm(user: ReturnType<typeof userEvent.setup>, values: Partial<Record<string, string>> = {}) {
  const fields: Record<string, string> = {
    Nombres: 'Rosa María',
    Apellidos: 'Aguilar Peña',
    CI: '8456123',
    ...values,
  }

  for (const [label, value] of Object.entries(fields)) {
    const input = screen.getByLabelText(new RegExp(`^${label}`))

    await user.clear(input)
    if (value !== '') await user.type(input, value)
  }
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('TemporaryAssistantsSection — lista', () => {
  it('criterio 1: muestra la sección y el botón «Crear auxiliar temporal» en un examen programado', async () => {
    await renderSection()

    expect(screen.getByRole('button', { name: 'Crear auxiliar temporal' })).toBeInTheDocument()
    expect(screen.getByText('Todavía no hay auxiliares temporales en este examen.')).toBeInTheDocument()
  })

  it('criterio 11: lista nombre, código, ambiente, vencimiento y estado de cada cuenta, sin el CI', async () => {
    await renderSection(data({ auxiliares: [assistant()] }))

    const row = within(screen.getByRole('listitem'))

    expect(row.getByText('Marta Quispe')).toBeInTheDocument()
    expect(row.queryByText('CI')).not.toBeInTheDocument()
    expect(row.queryByText('8456123')).not.toBeInTheDocument()
    expect(row.getByText('TMP4821')).toBeInTheDocument()
    expect(row.getByText('691A')).toBeInTheDocument()
    expect(row.getByText('01/12/2026, 23:59')).toBeInTheDocument()
    expect(row.getByText('Activo')).toBeInTheDocument()
  })

  it('muestra Activo, Vencido y Desactivado, con acciones solo para la cuenta activa', async () => {
    await renderSection(
      data({
        auxiliares: [
          assistant({ id_usuario: 'a', nombre_completo: 'Ana Activa' }),
          assistant({ id_usuario: 'b', nombre_completo: 'Beto Vencido', estado: 'VENCIDO' }),
          assistant({
            id_usuario: 'c',
            nombre_completo: 'Carla Cerrada',
            estado: 'DESACTIVADO',
            motivo_fin_etiqueta: 'Examen cancelado',
          }),
        ],
      })
    )

    expect(screen.getByText('Activo')).toBeInTheDocument()
    expect(screen.getByText('Vencido')).toBeInTheDocument()
    expect(screen.getByText('Desactivado')).toBeInTheDocument()
    expect(screen.getByText('Examen cancelado')).toBeInTheDocument()
    expect(screen.getAllByRole('button', { name: /^Desactivar a / })).toHaveLength(1)
    expect(screen.getAllByRole('button', { name: /^Regenerar contraseña de / })).toHaveLength(1)
  })

  it('criterio 12: con el examen terminado no hay botón de crear ni acciones, solo el aviso', async () => {
    await renderSection(data({ estado: 'FINALIZADO', editable: false, auxiliares: [assistant()] }))

    expect(screen.getByText('El examen ya terminó. Esta sección es de solo lectura.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Crear auxiliar temporal' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Desactivar|Regenerar/ })).not.toBeInTheDocument()
    expect(screen.getByText('Marta Quispe')).toBeInTheDocument()
  })

  it('un docente sin permiso (403) ve el aviso y ningún botón', async () => {
    list.mockRejectedValue(
      new ApiError(403, 'Solo el docente que creó el examen puede crear y modificar sus auxiliares temporales.')
    )
    render(<TemporaryAssistantsSection examId={EXAM_ID} />)

    expect(await screen.findByText('Sin permiso')).toBeInTheDocument()
    expect(screen.getByText(/Solo el docente que creó el examen/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Crear auxiliar temporal' })).not.toBeInTheDocument()
  })
})

describe('TemporaryAssistantsSection — creación', () => {
  it('criterio 2: valida cada campo y no envía nada', async () => {
    const user = userEvent.setup()
    await renderSection()

    await user.click(screen.getByRole('button', { name: 'Crear auxiliar temporal' }))
    const dialog = within(await screen.findByRole('dialog'))
    await fillForm(user, { Nombres: '', Apellidos: 'Pérez 2', CI: 'abc', Teléfono: '70abc' })
    await user.click(dialog.getByRole('button', { name: 'Crear auxiliar temporal' }))

    expect(dialog.getByText('Ingrese los nombres.')).toBeInTheDocument()
    expect(dialog.getByText(/Los apellidos solo pueden contener letras/)).toBeInTheDocument()
    expect(dialog.getByText('El CI no tiene un formato válido.')).toBeInTheDocument()
    expect(dialog.getByText('El teléfono no tiene un formato válido.')).toBeInTheDocument()
    expect(dialog.getByText('Debe elegir el ambiente del auxiliar temporal.')).toBeInTheDocument()
    expect(create).not.toHaveBeenCalled()
  })

  it('criterio 3: con varios ambientes hay que elegir uno y se envía el elegido', async () => {
    const user = userEvent.setup()
    create.mockResolvedValue(credentials)
    await renderSection()

    await user.click(screen.getByRole('button', { name: 'Crear auxiliar temporal' }))
    const dialog = within(await screen.findByRole('dialog'))
    await fillForm(user)
    await user.click(dialog.getByRole('combobox', { name: 'Ambiente' }))
    await user.click(await screen.findByRole('option', { name: '691B' }))
    await user.click(dialog.getByRole('button', { name: 'Crear auxiliar temporal' }))

    await waitFor(() =>
      expect(create).toHaveBeenCalledWith(EXAM_ID, {
        nombre: 'Rosa María',
        apellidos: 'Aguilar Peña',
        ci: '8456123',
        telefono: null,
        id_ambiente: 2,
      })
    )
  })

  it('criterio 3: con un solo ambiente se asigna automáticamente y no se pide elegirlo', async () => {
    const user = userEvent.setup()
    create.mockResolvedValue(credentials)
    await renderSection(data({ ambientes: [roomA] }))

    await user.click(screen.getByRole('button', { name: 'Crear auxiliar temporal' }))
    const dialog = within(await screen.findByRole('dialog'))

    const room = dialog.getByRole('combobox', { name: 'Ambiente' })
    expect(room).toBeDisabled()
    expect(room).toHaveTextContent('691A')

    await fillForm(user, { 'Teléfono \\(opcional\\)': '70123456' })
    await user.click(dialog.getByRole('button', { name: 'Crear auxiliar temporal' }))

    await waitFor(() => expect(create).toHaveBeenCalledTimes(1))
    expect(create.mock.calls[0][1]).toMatchObject({ telefono: '70123456', id_ambiente: null })
  })

  it('criterio 4: entrega el código y la contraseña una sola vez, con «Copiar» y el aviso', async () => {
    const user = userEvent.setup()
    create.mockResolvedValue(credentials)
    list.mockResolvedValue(data({ ambientes: [roomA] }))
    render(<TemporaryAssistantsSection examId={EXAM_ID} />)
    await user.click(await screen.findByRole('button', { name: 'Crear auxiliar temporal' }))
    await fillForm(user)
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Crear auxiliar temporal' }))

    const result = within(await screen.findByRole('dialog', { name: 'Auxiliar temporal creado' }))

    expect(result.getByText('TMP4999')).toBeInTheDocument()
    expect(result.getByText('Xk3pQ7mNd2')).toBeInTheDocument()
    expect(result.getByText(PASSWORD_NOTICE)).toBeInTheDocument()

    await user.click(result.getByRole('button', { name: 'Copiar contraseña' }))

    expect(await result.findByText('Copiado')).toBeInTheDocument()
    expect(await navigator.clipboard.readText()).toBe('Xk3pQ7mNd2')

    await user.click(result.getByRole('button', { name: 'Listo' }))

    await waitFor(() => expect(screen.queryByText('Xk3pQ7mNd2')).not.toBeInTheDocument())
    expect(list).toHaveBeenCalledTimes(2)
  })

  it('muestra el rechazo del servidor en el campo que corresponde', async () => {
    const user = userEvent.setup()
    create.mockRejectedValue(
      new ApiError(422, 'The given data was invalid.', {
        ci: ['Ya hay un auxiliar temporal vigente con este CI en el examen.'],
      })
    )
    await renderSection(data({ ambientes: [roomA] }))

    await user.click(screen.getByRole('button', { name: 'Crear auxiliar temporal' }))
    await fillForm(user)
    await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Crear auxiliar temporal' }))

    expect(await screen.findByText('Ya hay un auxiliar temporal vigente con este CI en el examen.')).toBeInTheDocument()
    expect(screen.getByRole('dialog')).toBeInTheDocument()
  })
})

describe('TemporaryAssistantsSection — desactivar y regenerar', () => {
  it('criterio 8: «Desactivar» pide confirmar con «Sí, desactivar» y vuelve a leer la lista', async () => {
    const user = userEvent.setup()
    deactivate.mockResolvedValue(undefined)
    await renderSection(data({ auxiliares: [assistant()] }))

    await user.click(screen.getByRole('button', { name: 'Desactivar a Marta Quispe' }))

    expect(deactivate).not.toHaveBeenCalled()

    list.mockResolvedValue(data({ auxiliares: [assistant({ estado: 'DESACTIVADO' })] }))
    await user.click(await screen.findByRole('button', { name: 'Sí, desactivar' }))

    await waitFor(() => expect(deactivate).toHaveBeenCalledWith(EXAM_ID, assistant().id_usuario))
    expect(await screen.findByText('Desactivado')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Desactivar a/ })).not.toBeInTheDocument()
  })

  it('cancelar la confirmación no hace nada', async () => {
    const user = userEvent.setup()
    await renderSection(data({ auxiliares: [assistant()] }))

    await user.click(screen.getByRole('button', { name: 'Desactivar a Marta Quispe' }))
    await user.click(await screen.findByRole('button', { name: 'Cancelar' }))

    expect(deactivate).not.toHaveBeenCalled()
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
  })

  it('criterio 9: «Regenerar contraseña» confirma y muestra la contraseña nueva una sola vez', async () => {
    const user = userEvent.setup()
    regeneratePassword.mockResolvedValue({ ...credentials, cod_sis: 'TMP4821', contrasenia: 'Nu3vaClave' })
    await renderSection(data({ auxiliares: [assistant()] }))

    await user.click(screen.getByRole('button', { name: 'Regenerar contraseña de Marta Quispe' }))
    await user.click(await screen.findByRole('button', { name: 'Sí, regenerar' }))

    const result = within(await screen.findByRole('dialog', { name: 'Contraseña regenerada' }))

    expect(result.getByText('Nu3vaClave')).toBeInTheDocument()
    expect(result.getByText(PASSWORD_NOTICE)).toBeInTheDocument()

    await user.click(result.getByRole('button', { name: 'Listo' }))

    await waitFor(() => expect(screen.queryByText('Nu3vaClave')).not.toBeInTheDocument())
  })

  it('un 409 del servidor se muestra en la confirmación sin cerrarla', async () => {
    const user = userEvent.setup()
    deactivate.mockRejectedValue(
      new ApiError(409, 'Este auxiliar temporal ya no está vigente: su cuenta no admite más cambios.')
    )
    await renderSection(data({ auxiliares: [assistant()] }))

    await user.click(screen.getByRole('button', { name: 'Desactivar a Marta Quispe' }))
    await user.click(await screen.findByRole('button', { name: 'Sí, desactivar' }))

    expect(await screen.findByText(/ya no está vigente: su cuenta no admite más cambios/)).toBeInTheDocument()
    expect(screen.getByRole('alertdialog')).toBeInTheDocument()
  })
})
