import { act, render } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith } from '@/test/http'
import type { OfficialExamSchedule } from '../types/exams.types'
import { ExamSchedulesProvider } from './useExamSchedules'

vi.mock('@/config/env', () => ({
  env: { examSchedulePollActiveMs: 1_000, examSchedulePollInactiveMs: 4_000 },
}))

const running: OfficialExamSchedule = {
  id_examen: 7, nombre_examen: 'Parcial', fecha: '2026-11-17', estado: 'EN_CURSO', es_creador: true,
  hora_servidor_en: '2026-11-17T14:00:00Z',
}
const scheduled = { ...running, estado: 'PROGRAMADO' } satisfies OfficialExamSchedule

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

function mount(rows: OfficialExamSchedule[], audience: 'teacher' | 'assistant' = 'teacher') {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
  vi.setSystemTime(new Date('2026-11-17T14:00:00Z'))
  const { calls } = mockApiWith(() => ({ body: { data: rows } }))
  render(<ExamSchedulesProvider audience={audience}><span /></ExamSchedulesProvider>)
  return calls
}

function setHidden(hidden: boolean) {
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden })
  document.dispatchEvent(new Event('visibilitychange'))
}

afterEach(() => {
  setHidden(false)
  vi.useRealTimers()
})

describe('HU-047 · Sondeo del horario oficial', () => {
  it('el docente consulta solo el endpoint liviano de horarios y no el listado completo', async () => {
    const calls = mount([running])
    await advance(0)

    expect(calls).toHaveLength(1)
    expect(calls[0].url).toMatch(/\/examenes\/horarios$/)
  })

  it('el auxiliar conserva su propio endpoint de horarios asignados', async () => {
    const calls = mount([running], 'assistant')
    await advance(0)

    expect(calls[0].url).toMatch(/\/auxiliar\/examenes\/horario$/)
  })

  it('con un examen en curso consulta con el intervalo activo configurado', async () => {
    const calls = mount([running])
    await advance(0)
    await advance(900)
    expect(calls).toHaveLength(1)
    await advance(100)
    expect(calls).toHaveLength(2)
  })

  it('sin exámenes en curso consulta con el intervalo inactivo configurado', async () => {
    const calls = mount([scheduled])
    await advance(0)
    await advance(3_900)
    expect(calls).toHaveLength(1)
    await advance(100)
    expect(calls).toHaveLength(2)
  })

  it('se pausa con la pestaña oculta y vuelve a consultar al mostrarse', async () => {
    const calls = mount([running])
    await advance(0)
    setHidden(true)
    await advance(10_000)
    expect(calls).toHaveLength(1)

    setHidden(false)
    await advance(0)
    expect(calls).toHaveLength(2)
  })
})
