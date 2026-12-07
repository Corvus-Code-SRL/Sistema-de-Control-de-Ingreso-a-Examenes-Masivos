
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ApiError } from '@/lib/api-client'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { renderWithRouter } from '@/test/render'
import { assistantsService } from '../services/assistantsService'
import { temporaryAssistantService } from '../services/temporaryAssistantService'
import type {
  Assistant,
  ExamAssistant,
  ExamAssistantsData,
  SuggestedAssistant,
} from '../types/assistant.types'
import { ExamAssistantsPage } from './ExamAssistantsPage'

vi.mock('../services/assistantsService', () => ({
  assistantsService: {
    listExamAssistants: vi.fn(),
    suggestedForExam: vi.fn(),
    search: vi.fn(),
    enableForExam: vi.fn(),
    removeFromExam: vi.fn(),
    assignClassroom: vi.fn(),
  },
}))

// La sección de auxiliares temporales (HU-067) pide su lista al montarse: sin este mock haría una llamada real.
vi.mock('../services/temporaryAssistantService', () => ({
  temporaryAssistantService: {
    list: vi.fn(),
    create: vi.fn(),
    regeneratePassword: vi.fn(),
    deactivate: vi.fn(),
  },
}))

const listExamAssistants = vi.mocked(assistantsService.listExamAssistants)
const suggestedForExam = vi.mocked(assistantsService.suggestedForExam)
const search = vi.mocked(assistantsService.search)
const listTemporary = vi.mocked(temporaryAssistantService.list)
const enableForExam = vi.mocked(assistantsService.enableForExam)
const removeFromExam = vi.mocked(assistantsService.removeFromExam)
const assignClassroom = vi.mocked(assistantsService.assignClassroom)

const roomA = { id_ambiente: 1, nro_aula: '691A', capacidad: 40 }
const roomB = { id_ambiente: 2, nro_aula: '691B', capacidad: 40 }
const ROOM_LABEL = 'Ambiente de Iván Choque'

const assistant: Assistant = {
  id_usuario: '00000000-0000-4000-8000-000000000093',
  nombre: 'Iván',
  apellido_paterno: 'Choque',
  apellido_materno: null,
  nombre_completo: 'Iván Choque',
  cod_sis: '209900093',
  correo: 'ivan@umss.edu',
}

const suggested: SuggestedAssistant = {
  id_usuario: assistant.id_usuario,
  nombre_completo: assistant.nombre_completo,
  cod_sis: assistant.cod_sis,
  habilitado: false,
}

const enabledAssistant: ExamAssistant = {
  id_examen: 9,
  id_usuario: assistant.id_usuario,
  id_ambiente: null,
  nombre_completo: assistant.nombre_completo,
  cod_sis: assistant.cod_sis,
  ambiente: null,
}

function examData(
  overrides: Partial<ExamAssistantsData> = {}
): ExamAssistantsData {
  return {
    estado: 'PROGRAMADO',
    editable: true,
    ambientes: [
      { id_ambiente: 1, nro_aula: '691A', capacidad: 40 },
    ],
    auxiliares: [],
    ...overrides,
  }
}

function renderPage(examId = '9', search = '') {
  return renderWithRouter(<ExamAssistantsPage />, {
    route: `/examenes/${examId}/auxiliares${search}`,
    path: '/examenes/:examId/auxiliares',
  })
}

describe('ExamAssistantsPage', () => {
  beforeEach(() => {
    vi.resetAllMocks()

    listExamAssistants.mockResolvedValue(examData())
    suggestedForExam.mockResolvedValue([])
    search.mockResolvedValue([])
    enableForExam.mockResolvedValue(undefined)
    removeFromExam.mockResolvedValue(undefined)
    listTemporary.mockResolvedValue({
      estado: 'PROGRAMADO',
      nombre_examen: 'Parcial',
      editable: true,
      ambientes: [],
      auxiliares: [],
    })
  })

  it('sin auxiliares sugeridos (un Invitado no tiene grupos con auxiliares) muestra el aviso y sigue permitiendo buscar', async () => {
    suggestedForExam.mockResolvedValue([])

    renderPage()

    expect(await screen.findByText('Auxiliares sugeridos')).toBeVisible()
    expect(
      screen.getByText(/No hay auxiliares sugeridos. Puede buscar otros auxiliares registrados en el sistema./)
    ).toBeVisible()
    expect(
      screen.getByRole('textbox', { name: /buscar auxiliar por nombre o código sis/i })
    ).toBeEnabled()
  })

  it.each(['ivan', '209900093'])(
    'busca auxiliares por nombre o SIS usando %s',
    async (criteria) => {
      search.mockResolvedValue([assistant])

      renderPage()

      const input = await screen.findByRole('textbox', {
        name: /buscar auxiliar por nombre o código sis/i,
      })

      fireEvent.change(input, {
        target: { value: criteria },
      })

      await waitFor(() => {
        expect(search).toHaveBeenCalledWith(
          criteria,
          expect.any(AbortSignal)
        )
      })

      expect(await screen.findByText('Iván Choque')).toBeVisible()
      expect(screen.getByText('SIS: 209900093')).toBeVisible()
    }
  )

  it('habilita un auxiliar sugerido y actualiza la lista', async () => {
    suggestedForExam.mockResolvedValue([suggested])

    listExamAssistants
      .mockResolvedValueOnce(examData())
      .mockResolvedValueOnce(
        examData({ auxiliares: [enabledAssistant] })
      )

    renderPage()

    expect(await screen.findByText('Iván Choque')).toBeVisible()

    fireEvent.click(
      screen.getByRole('button', { name: 'Habilitar' })
    )

    await waitFor(() => {
      expect(enableForExam).toHaveBeenCalledWith(
        9,
        assistant.id_usuario
      )
    })

    expect(
      await screen.findByText('Auxiliar habilitado correctamente.')
    ).toBeVisible()

    const section = screen
      .getByRole('heading', { name: 'Auxiliares habilitados' })
      .closest('section')

    expect(section).not.toBeNull()
    expect(await within(section!).findByText('Iván Choque')).toBeVisible()
  })

  it('muestra Habilitado y desactiva el botón de un auxiliar existente', async () => {
    suggestedForExam.mockResolvedValue([suggested])

    listExamAssistants.mockResolvedValue(
      examData({ auxiliares: [enabledAssistant] })
    )

    renderPage()

    const button = await screen.findByRole('button', {
      name: 'Habilitado',
    })

    expect(button).toBeDisabled()

    fireEvent.click(button)

    expect(enableForExam).not.toHaveBeenCalled()
  })

  it('quita un auxiliar únicamente después de confirmar', async () => {
    listExamAssistants
      .mockResolvedValueOnce(
        examData({ auxiliares: [enabledAssistant] })
      )
      .mockResolvedValueOnce(examData())

    renderPage()

    expect(await screen.findByText('Iván Choque')).toBeVisible()

    fireEvent.click(
      screen.getByRole('button', { name: 'Quitar' })
    )

    const dialog = await screen.findByRole('dialog')

    expect(
      within(dialog).getByText('Quitar auxiliar del examen')
    ).toBeVisible()

    expect(removeFromExam).not.toHaveBeenCalled()

    fireEvent.click(
      within(dialog).getByRole('button', { name: 'Sí, quitar' })
    )

    await waitFor(() => {
      expect(removeFromExam).toHaveBeenCalledWith(
        9,
        assistant.id_usuario
      )
    })

    expect(
      await screen.findByText('Auxiliar quitado correctamente.')
    ).toBeVisible()

    expect(
      screen.getByText('Todavía no hay auxiliares habilitados.')
    ).toBeVisible()
  })

  it('muestra el error 422 al intentar habilitar un auxiliar', async () => {
    suggestedForExam.mockResolvedValue([suggested])

    enableForExam.mockRejectedValue(
      new Error(
        'El auxiliar ya está asignado a otro examen en un ambiente diferente durante un horario que se superpone.'
      )
    )

    renderPage()

    expect(await screen.findByText('Iván Choque')).toBeVisible()

    fireEvent.click(
      screen.getByRole('button', { name: 'Habilitar' })
    )

    expect(
      await screen.findByText(
        'El auxiliar ya está asignado a otro examen en un ambiente diferente durante un horario que se superpone.'
      )
    ).toHaveAttribute('role', 'alert')

    expect(
      screen.getByText('Todavía no hay auxiliares habilitados.')
    ).toBeVisible()
  })

  it('permite consultar pero no modificar auxiliares con el control de ingreso abierto', async () => {
    listExamAssistants.mockResolvedValue(
      examData({
        estado: 'PROGRAMADO',
        editable: false,
        auxiliares: [enabledAssistant],
      })
    )

    suggestedForExam.mockResolvedValue([
        suggested,
        {
            id_usuario: '00000000-0000-4000-8000-000000000095',
            nombre_completo: 'Carlos Mendoza',
            cod_sis: '209900095',
            habilitado: false,
        },
    ])

    renderPage()

    expect((await screen.findAllByText('Iván Choque')).length).toBeGreaterThan(0)

    expect(
      screen.getByRole('status')
    ).toHaveTextContent(
      'Esta vista es de solo lectura.'
    )

    expect(
      screen.queryByRole('textbox', {
        name: /buscar auxiliar/i,
      })
    ).not.toBeInTheDocument()

    expect(
      screen.queryByRole('button', { name: 'Quitar' })
    ).not.toBeInTheDocument()

    expect(
      screen.queryByRole('button', { name: 'Habilitar' })
    ).not.toBeInTheDocument()

    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
    expect(enableForExam).not.toHaveBeenCalled()
    expect(removeFromExam).not.toHaveBeenCalled()
  })

  it('con un solo ambiente el selector aparece preseleccionado y bloqueado', async () => {
    listExamAssistants.mockResolvedValue(examData({ auxiliares: [enabledAssistant] }))

    renderPage()

    const select = await screen.findByRole('combobox', { name: ROOM_LABEL })

    expect(select).toBeDisabled()
    expect(select).toHaveTextContent('691A')
    expect(screen.queryByText('Sin ambiente')).not.toBeInTheDocument()
    expect(assignClassroom).not.toHaveBeenCalled()
  })

  it('con varios ambientes guarda al elegir, bloquea el selector mientras guarda y avisa', async () => {
    const user = userEvent.setup()
    let finish: () => void = () => undefined
    assignClassroom.mockReturnValue(
      new Promise((resolve) => {
        finish = () => resolve({ ...enabledAssistant, id_ambiente: 2, ambiente: roomB })
      })
    )
    listExamAssistants
      .mockResolvedValueOnce(examData({ ambientes: [roomA, roomB], auxiliares: [enabledAssistant] }))
      .mockResolvedValue(
        examData({ ambientes: [roomA, roomB], auxiliares: [{ ...enabledAssistant, id_ambiente: 2, ambiente: roomB }] })
      )

    renderPage()

    expect(await screen.findByText('1 auxiliar sin ambiente')).toBeVisible()
    await user.click(await screen.findByRole('combobox', { name: ROOM_LABEL }))
    await user.click(await screen.findByRole('option', { name: '691B' }))

    expect(assignClassroom).toHaveBeenCalledExactlyOnceWith(9, assistant.id_usuario, 2)
    expect(screen.getByRole('combobox', { name: ROOM_LABEL })).toBeDisabled()

    finish()

    expect(await screen.findByText('Ambiente asignado')).toBeVisible()
    await waitFor(() => expect(screen.getByRole('combobox', { name: ROOM_LABEL })).toHaveTextContent('691B'))
    expect(screen.getByRole('combobox', { name: ROOM_LABEL })).toBeEnabled()
    expect(listExamAssistants).toHaveBeenCalledTimes(2)
    expect(screen.queryByText('1 auxiliar sin ambiente')).not.toBeInTheDocument()
  })

  it('si el control de ingreso ya se abrió (409) muestra el mensaje y restaura el valor anterior', async () => {
    const user = userEvent.setup()
    const message = 'El control de ingreso del examen ya se inició: los ambientes de los auxiliares quedaron fijos.'
    assignClassroom.mockRejectedValue(new ApiError(409, message))
    listExamAssistants
      .mockResolvedValueOnce(
        examData({ ambientes: [roomA, roomB], auxiliares: [{ ...enabledAssistant, id_ambiente: 1, ambiente: roomA }] })
      )
      .mockResolvedValue(
        examData({
          editable: false,
          ambientes: [roomA, roomB],
          auxiliares: [{ ...enabledAssistant, id_ambiente: 1, ambiente: roomA }],
        })
      )

    renderPage()

    await user.click(await screen.findByRole('combobox', { name: ROOM_LABEL }))
    await user.click(await screen.findByRole('option', { name: '691B' }))

    expect(await screen.findByText(message)).toBeVisible()
    await waitFor(() => expect(screen.queryByRole('combobox', { name: ROOM_LABEL })).not.toBeInTheDocument())
    expect(screen.getByText('691A')).toBeVisible()
  })

  it('un error distinto de 409 conserva el ambiente anterior y muestra el motivo', async () => {
    const user = userEvent.setup()
    assignClassroom.mockRejectedValue(new ApiError(500, 'No se pudo asignar el ambiente.'))
    listExamAssistants.mockResolvedValue(
      examData({ ambientes: [roomA, roomB], auxiliares: [{ ...enabledAssistant, id_ambiente: 1, ambiente: roomA }] })
    )

    renderPage()

    await user.click(await screen.findByRole('combobox', { name: ROOM_LABEL }))
    await user.click(await screen.findByRole('option', { name: '691B' }))

    expect(await screen.findByText('No se pudo asignar el ambiente.')).toBeVisible()
    await waitFor(() => expect(screen.getByRole('combobox', { name: ROOM_LABEL })).toBeEnabled())
    expect(screen.getByRole('combobox', { name: ROOM_LABEL })).toHaveTextContent('691A')
  })

  it('apila nombre, selector y «Quitar» en móvil con clases responsivas', async () => {
    listExamAssistants.mockResolvedValue(
      examData({ ambientes: [roomA, roomB], auxiliares: [{ ...enabledAssistant, id_ambiente: 1, ambiente: roomA }] })
    )

    renderPage()

    const row = (await screen.findByRole('combobox', { name: ROOM_LABEL })).closest('li')

    expect(row).toHaveClass('flex-col', 'sm:flex-row')
    expect(screen.getByRole('button', { name: 'Quitar' })).toHaveClass('w-full', 'sm:w-auto')
  })

  it('con el examen no editable muestra el ambiente como texto, sin selector', async () => {
    listExamAssistants.mockResolvedValue(
      examData({
        editable: false,
        ambientes: [roomA, roomB],
        auxiliares: [{ ...enabledAssistant, id_ambiente: 2, ambiente: roomB }],
      })
    )

    renderPage()

    expect(await screen.findByText('691B')).toBeVisible()
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
  })


  it('rechaza un identificador de examen inválido', async () => {
    renderPage('abc')

    expect(
      await screen.findByRole('alert')
    ).toHaveTextContent(
      'El identificador del examen no es válido.'
    )

    expect(listExamAssistants).not.toHaveBeenCalled()
    expect(suggestedForExam).not.toHaveBeenCalled()
  })

  it.each([
    ['?grupo=100', '/examenes/9?grupo=100'],
    ['', '/examenes/9'],
    ['?grupo=abc', '/examenes/9'],
    ['?grupo=0', '/examenes/9'],
    ['?grupo=2147483648', '/examenes/9'],
  ])('con %s el regreso y el breadcrumb apuntan a %s sin alterar las consultas', async (search, destination) => {
    renderPage('9', search)
    await screen.findByText('Todavía no hay auxiliares habilitados.')
    expect(screen.getByRole('link', { name: 'Volver al examen' })).toHaveAttribute('href', destination)
    const breadcrumbs = within(screen.getByRole('navigation', { name: 'breadcrumb' }))
    expect(breadcrumbs.getByRole('link', { name: 'Detalle' })).toHaveAttribute('href', destination)
    if (search === '?grupo=100') {
      expect(breadcrumbs.getByRole('link', { name: 'Exámenes del grupo' })).toHaveAttribute('href', '/grupos/100/examenes')
    } else {
      expect(breadcrumbs.getByRole('link', { name: 'Exámenes' })).toHaveAttribute('href', '/examenes/programados')
      expect(breadcrumbs.queryByRole('link', { name: 'Exámenes del grupo' })).not.toBeInTheDocument()
    }
    expect(listExamAssistants).toHaveBeenCalledExactlyOnceWith(9, expect.any(AbortSignal))
    expect(suggestedForExam).toHaveBeenCalledExactlyOnceWith(9, expect.any(AbortSignal))
    expect(enableForExam).not.toHaveBeenCalled()
    expect(removeFromExam).not.toHaveBeenCalled()
  })

})
