import { render, screen, waitFor, waitForElementToBeRemoved } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { mockApiOnce } from '@/test/http'
import type { Exam } from '../types/exams.types'
import { ASSISTANTS_EXAM_PICKER, EDIT_EXAM_PICKER } from '../utils/examPickerConfigs'
import { ExamPickerPage } from './ExamPickerPage'

function makeExam(overrides: Partial<Exam> = {}): Exam {
  return {
    id_examen: 1,
    nombre_examen: 'Primer parcial',
    fecha: '2026-12-01',
    hora_inicio: '08:00:00',
    hora_fin: '10:00:00',
    duracion: 120,
    normas: null,
    estado: 'PROGRAMADO',
    id_tipo_examen: 1,
    id_carrera: 2,
    id_materia: 3,
    id_usuario_docente: 'DOC-1',
    es_creador: true,
    materia: { id_materia: 3, nombre: 'Cálculo II', codigo: 'MAT-102' },
    ...overrides,
  }
}

function renderPicker(config: typeof ASSISTANTS_EXAM_PICKER) {
  return render(
    <MemoryRouter initialEntries={['/examenes/elegir']}>
      <Routes>
        <Route path="/examenes/elegir" element={<ExamPickerPage config={config} />} />
        <Route path="/examenes/nuevo" element={<p>Pantalla de registro</p>} />
        <Route path="/examenes/:examId/auxiliares" element={<p>Pantalla de auxiliares</p>} />
        <Route path="/examenes/:examId/editar" element={<p>Pantalla de edición</p>} />
      </Routes>
    </MemoryRouter>
  )
}

async function waitForLoad() {
  await waitForElementToBeRemoved(() => screen.queryByRole('status'))
}

async function optionNames(user: ReturnType<typeof userEvent.setup>): Promise<string[]> {
  await user.click(screen.getByRole('combobox', { name: 'Examen' }))

  return (await screen.findAllByRole('option')).map((option) => option.textContent ?? '')
}

describe('ExamPickerPage — Habilitar auxiliar', () => {
  it('ofrece solo mis exámenes programados o en curso, sin colaboraciones ni terminados', async () => {
    const user = userEvent.setup()
    mockApiOnce({
      body: {
        data: [
          makeExam({ id_examen: 1, nombre_examen: 'Parcial propio' }),
          makeExam({ id_examen: 2, nombre_examen: 'Final en curso', estado: 'EN_CURSO' }),
          makeExam({ id_examen: 3, nombre_examen: 'Examen de colega', es_creador: false }),
          makeExam({ id_examen: 4, nombre_examen: 'Examen terminado', estado: 'FINALIZADO' }),
          makeExam({ id_examen: 5, nombre_examen: 'Examen cancelado', estado: 'CANCELADO' }),
        ],
      },
    })

    renderPicker(ASSISTANTS_EXAM_PICKER)
    await waitForLoad()

    const names = await optionNames(user)

    expect(names).toHaveLength(2)
    expect(names[0]).toBe('Parcial propio · Cálculo II · 01/12/2026 · 08:00')
    expect(names[1]).toBe('Final en curso · Cálculo II · 01/12/2026 · 08:00 · En curso')
  })

  it('con un solo examen igual muestra el selector y no entra solo', async () => {
    mockApiOnce({ body: { data: [makeExam()] } })

    renderPicker(ASSISTANTS_EXAM_PICKER)
    await waitForLoad()

    expect(screen.getByRole('combobox', { name: 'Examen' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Continuar' })).toBeDisabled()
    expect(screen.queryByText('Pantalla de auxiliares')).not.toBeInTheDocument()
  })

  it('al elegir un examen y continuar lleva a la pantalla de auxiliares de ese examen', async () => {
    const user = userEvent.setup()
    mockApiOnce({ body: { data: [makeExam({ id_examen: 7, nombre_examen: 'Parcial siete' })] } })

    renderPicker(ASSISTANTS_EXAM_PICKER)
    await waitForLoad()

    await user.click(screen.getByRole('combobox', { name: 'Examen' }))
    await user.click(await screen.findByRole('option', { name: /Parcial siete/ }))
    await user.click(screen.getByRole('button', { name: 'Continuar' }))

    expect(await screen.findByText('Pantalla de auxiliares')).toBeInTheDocument()
  })

  it('sin exámenes elegibles muestra el estado vacío con el enlace a «Registrar examen»', async () => {
    const user = userEvent.setup()
    mockApiOnce({
      body: { data: [makeExam({ es_creador: false }), makeExam({ id_examen: 2, estado: 'FINALIZADO' })] },
    })

    renderPicker(ASSISTANTS_EXAM_PICKER)
    await waitForLoad()

    expect(screen.getByText('No tiene exámenes para habilitar auxiliares')).toBeInTheDocument()
    expect(screen.queryByRole('combobox', { name: 'Examen' })).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Registrar examen' }))

    expect(await screen.findByText('Pantalla de registro')).toBeInTheDocument()
  })
})

describe('ExamPickerPage — Editar examen', () => {
  it('ofrece solo mis exámenes programados: un examen en curso no se edita', async () => {
    const user = userEvent.setup()
    mockApiOnce({
      body: {
        data: [
          makeExam({ id_examen: 1, nombre_examen: 'Parcial propio' }),
          makeExam({ id_examen: 2, nombre_examen: 'Final en curso', estado: 'EN_CURSO' }),
          makeExam({ id_examen: 3, nombre_examen: 'Examen de colega', es_creador: false }),
        ],
      },
    })

    renderPicker(EDIT_EXAM_PICKER)
    await waitForLoad()

    expect(await optionNames(user)).toEqual(['Parcial propio · Cálculo II · 01/12/2026 · 08:00'])
  })

  it('al continuar lleva a la edición del examen elegido', async () => {
    const user = userEvent.setup()
    mockApiOnce({ body: { data: [makeExam({ id_examen: 9, nombre_examen: 'Parcial nueve' })] } })

    renderPicker(EDIT_EXAM_PICKER)
    await waitForLoad()

    await user.click(screen.getByRole('combobox', { name: 'Examen' }))
    await user.click(await screen.findByRole('option', { name: /Parcial nueve/ }))
    await user.click(screen.getByRole('button', { name: 'Continuar' }))

    expect(await screen.findByText('Pantalla de edición')).toBeInTheDocument()
  })
})

describe('ExamPickerPage — carga', () => {
  it('pide todos los exámenes del docente, sin filtro de vista que pueda ocultar alguno', async () => {
    mockApiOnce({ body: { data: [makeExam()] } })

    renderPicker(ASSISTANTS_EXAM_PICKER)
    await waitForLoad()

    await waitFor(() => expect(fetch).toHaveBeenCalled())
    const urls = (fetch as unknown as { mock: { calls: unknown[][] } }).mock.calls.map((call) => String(call[0]))

    expect(urls.every((url) => !url.includes('vista='))).toBe(true)
  })
})
