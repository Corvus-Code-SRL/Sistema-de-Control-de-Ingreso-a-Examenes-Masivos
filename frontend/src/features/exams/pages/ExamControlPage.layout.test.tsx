import type { ReactNode } from 'react'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import { ExamScheduleNotices } from '../components/ExamScheduleNotices'
import { ExamSchedulesProvider } from '../hooks/useExamSchedules'
import { DESKTOP_QUERY } from '../hooks/useFinishPlacement'
import type { OfficialExamSchedule } from '../types/exams.types'
import { ExamControlPage } from './ExamControlPage'

vi.mock('@/features/auth', async (importOriginal) => {
  const original = await importOriginal<typeof import('@/features/auth')>()
  return { ...original, useCurrentUser: () => ({ capabilities: original.capabilitiesOf('Docente') }) }
})
vi.mock('@/components/layout/AppShell', () => ({
  AppShell: ({ children }: { children: ReactNode }) => <main>{children}</main>,
}))
vi.mock('../components/ExamControlTotals', () => ({ ExamControlTotals: () => <p>Totales del ingreso</p> }))
vi.mock('../components/ExamTimerPanel', () => ({ ExamTimerPanel: () => <p>Panel del cronómetro</p> }))

const exam: OfficialExamSchedule = {
  id_examen: 8, nombre_examen: 'Parcial de Álgebra', estado: 'EN_CURSO', fecha: '2026-10-29',
  inicio_programado: '2026-10-29T13:00:00Z', fin_programado_en: '2026-10-29T15:00:00Z',
  fin_efectivo_en: '2026-10-29T15:00:00Z', plazo_cierre_automatico_en: '2026-10-29T15:10:00Z',
  horario_ampliado: false, hora_servidor_en: '2026-10-29T14:00:00Z', es_creador: true,
  opciones_ampliacion: [], grupos: [],
}

/** `matchMedia` simulado para los dos anchos, con aviso de cambio como el navegador. */
function mockWidth(initial: 'escritorio' | 'móvil') {
  let desktop = initial === 'escritorio'
  const listeners = new Set<() => void>()
  vi.stubGlobal('matchMedia', (query: string) => ({
    get matches() { return query === DESKTOP_QUERY && desktop },
    media: query,
    addEventListener: (_: string, listener: () => void) => listeners.add(listener),
    removeEventListener: (_: string, listener: () => void) => listeners.delete(listener),
  }))
  return async (width: 'escritorio' | 'móvil') => {
    await act(async () => {
      desktop = width === 'escritorio'
      listeners.forEach((listener) => listener())
    })
  }
}

async function mount() {
  mockApiWith(() => ({ body: { data: [exam] } }))
  renderWithRouter(
    <ExamSchedulesProvider audience="teacher">
      <ExamControlPage />
      <ExamScheduleNotices />
    </ExamSchedulesProvider>,
    { route: '/examenes/control' },
  )
  await screen.findByRole('heading', { name: exam.nombre_examen })
}

const summary = () => screen.getByRole('region', { name: exam.nombre_examen })
const finishButtons = () => screen.queryAllByRole('button', { name: 'Terminar examen' })

function expectSingle(place: 'cabecera' | 'final') {
  const buttons = finishButtons()
  expect(buttons).toHaveLength(1)
  expect(screen.getAllByRole('region', { name: 'Finalización del examen' })).toHaveLength(1)
  expect(screen.getAllByText('Esta acción es irreversible.')).toHaveLength(1)
  if (place === 'cabecera') {
    expect(summary()).toContainElement(buttons[0])
  } else {
    expect(summary()).not.toContainElement(buttons[0])
    expect(screen.getByText('Panel del cronómetro').compareDocumentPosition(buttons[0]))
      .toBe(Node.DOCUMENT_POSITION_FOLLOWING)
  }
}

describe('HU-047: lugar de «Terminar examen» en «Control del examen»', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    sessionStorage.clear()
    localStorage.clear()
  })

  it('en escritorio va una sola vez en la cabecera de los datos, junto al estado', async () => {
    mockWidth('escritorio')
    await mount()
    expectSingle('cabecera')
    expect(within(summary()).getByText('En curso')).toBeInTheDocument()
  })

  it('en móvil sigue una sola vez al final', async () => {
    mockWidth('móvil')
    await mount()
    expectSingle('final')
  })

  it('cambia de sitio al cruzar el corte si no se está usando', async () => {
    const resize = mockWidth('móvil')
    await mount()
    await resize('escritorio')
    expectSingle('cabecera')
    await resize('móvil')
    expectSingle('final')
  })

  it('con el diálogo abierto no se vuelve a montar y al cerrarlo el foco regresa al mismo botón', async () => {
    const resize = mockWidth('escritorio')
    await mount()
    const user = userEvent.setup()
    const button = finishButtons()[0]
    await user.click(button)
    const dialog = screen.getByRole('dialog', { name: /Terminar el examen/ })

    await resize('móvil')
    expect(dialog).toBeInTheDocument()
    expect(button).toBeInTheDocument()

    await user.click(within(dialog).getByRole('button', { name: 'Cancelar' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    await waitFor(() => expect(button).toHaveFocus())
    expectSingle('cabecera')

    // En cuanto el foco sale, pasan a su sitio.
    await act(async () => { button.blur() })
    await waitFor(() => expect(button).not.toBeInTheDocument())
    expectSingle('final')
  })
})
