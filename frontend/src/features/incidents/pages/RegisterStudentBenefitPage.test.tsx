import type { ReactNode } from 'react'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { renderWithRouter } from '@/test/render'
import { mockApiWith } from '@/test/http'
import type { ExamWorkspace, WorkspaceExam } from '../types/exam-workspace.types'
import { RegisterStudentBenefitPage } from './RegisterStudentBenefitPage'

vi.mock('@/components/layout/AppShell', () => ({
  AppShell: ({ children }: { children: ReactNode }) => <main>{children}</main>,
}))

const exam7: WorkspaceExam = { id_examen: 7, nombre_examen: 'Parcial', fecha: '2026-10-30', estado: 'EN_CURSO' }
const room = { id_ambiente: 5, nro_aula: '691A' }

const workspace: ExamWorkspace = {
  examen: exam7,
  ambiente_control: null,
  ambientes: [room],
  hora_servidor: '2026-10-30T12:30:00Z',
  estudiantes: [
    {
      id_estudiante: 19, cod_sis: '202309201', nombre_completo: 'Carlos Rocha', estado_ingreso: 'INGRESO',
      ambiente: room, beneficio: null,
    },
    {
      id_estudiante: 20, cod_sis: '202309202', nombre_completo: 'Lucía Vargas', estado_ingreso: 'CON_RETRASO',
      ambiente: room, beneficio: { registrado_en: '2026-10-30T12:20:00Z', otorgante: 'Ana Rojas' },
    },
  ],
  paginacion: { current_page: 1, last_page: 1, total: 2 },
}

let exams: WorkspaceExam[]
let context: ExamWorkspace
let postStatus: number

beforeEach(() => {
  exams = [exam7]
  context = structuredClone(workspace)
  postStatus = 201
})

function setup() {
  const api = mockApiWith(({ url, method }) => {
    const path = new URL(url).pathname
    if (path.endsWith('/beneficios/examenes')) {
      return { body: { data: exams, meta: { current_page: 1, last_page: 1, total: exams.length } } }
    }
    if (path.endsWith('/beneficios/examenes/7/contexto')) return { body: { data: structuredClone(context) } }
    if (method === 'POST' && path.endsWith('/examenes/7/estudiantes/19/beneficios')) {
      if (postStatus !== 201) {
        return { status: postStatus, body: { message: 'El estudiante ya tiene un beneficio registrado en este examen.' } }
      }
      context.estudiantes[0].beneficio = { registrado_en: '2026-10-30T12:35:00Z', otorgante: 'Docente Prueba' }
      return {
        status: 201,
        body: { mensaje: 'Beneficio registrado', data: { id_beneficio: 1, id_examen: 7, id_estudiante: 19, registrado_en: '' } },
      }
    }
    throw new Error(`Petición no esperada: ${method} ${url}`)
  })
  renderWithRouter(<RegisterStudentBenefitPage />, { route: '/estudiante-beneficio', path: '/estudiante-beneficio' })
  return { ...api, user: userEvent.setup({ applyAccept: false }) }
}

describe('Registrar estudiante con beneficio (HU-057)', () => {
  it('sin exámenes en curso muestra el estado vacío propio', async () => {
    exams = []
    setup()

    expect(await screen.findByText('No tiene exámenes en curso para registrar beneficios')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Registrar beneficio' })).not.toBeInTheDocument()
  })

  it('lista a los presentes; quien ya tiene beneficio muestra la hora y quién lo registró, sin botón', async () => {
    setup()

    expect(await screen.findByText('Carlos Rocha')).toBeInTheDocument()
    expect(screen.getByText('Presente con retraso')).toBeInTheDocument()
    expect(screen.getByText(/Beneficio registrado a las 08:20 por Ana Rojas/)).toBeInTheDocument()
    expect(screen.getAllByRole('button', { name: 'Registrar beneficio' })).toHaveLength(1)
  })

  it('pide confirmación y registra el beneficio; la lista se actualiza con quien lo registró', async () => {
    const { user, calls } = setup()

    await user.click(await screen.findByRole('button', { name: 'Registrar beneficio' }))
    const dialog = await screen.findByRole('alertdialog')
    expect(within(dialog).getByText('Carlos Rocha')).toBeInTheDocument()
    expect(calls.some((call) => call.method === 'POST')).toBe(false)

    await user.click(within(dialog).getByRole('button', { name: 'Registrar' }))

    expect(await screen.findByText('Beneficio registrado')).toBeInTheDocument()
    await waitFor(() => expect(screen.getByText(/por Docente Prueba/)).toBeInTheDocument())
    expect(screen.queryByRole('button', { name: 'Registrar beneficio' })).not.toBeInTheDocument()
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(1)
  })

  it('cancelar la confirmación no registra nada', async () => {
    const { user, calls } = setup()

    await user.click(await screen.findByRole('button', { name: 'Registrar beneficio' }))
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Cancelar' }))

    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument())
    expect(calls.some((call) => call.method === 'POST')).toBe(false)
  })

  it('si el servidor responde 409 muestra su mensaje y actualiza la lista', async () => {
    postStatus = 409
    const { user } = setup()

    await user.click(await screen.findByRole('button', { name: 'Registrar beneficio' }))
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Registrar' }))

    expect(
      await screen.findByText('El estudiante ya tiene un beneficio registrado en este examen.'),
    ).toBeInTheDocument()
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument())
  })
})
