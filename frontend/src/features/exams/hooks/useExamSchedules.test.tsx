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

  it('al recuperar el foco consulta de inmediato sin esperar el intervalo', async () => {
    const calls = mount([scheduled])
    await advance(0)

    window.dispatchEvent(new Event('focus'))
    await advance(0)
    expect(calls).toHaveLength(2)
  })

  it('tras un 429 espera el Retry-After aunque se pida consultar antes', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    let requests = 0
    const { calls } = mockApiWith(() => (++requests === 1
      ? { status: 429, body: { message: 'Demasiadas solicitudes' }, headers: { 'Retry-After': '10' } }
      : { body: { data: [running] } }))
    render(<ExamSchedulesProvider audience="teacher"><span /></ExamSchedulesProvider>)
    await advance(0)
    expect(calls).toHaveLength(1)

    window.dispatchEvent(new Event('focus'))
    await advance(9_900)
    expect(calls).toHaveLength(1)

    await advance(100)
    expect(calls).toHaveLength(2)
  })

  it('nunca superpone dos consultas aunque lleguen varios pedidos a la vez', async () => {
    const calls = mount([scheduled])
    window.dispatchEvent(new Event('focus'))
    setHidden(false)
    window.dispatchEvent(new Event('focus'))
    await advance(0)

    // La consulta inicial más un único turno que agrupa los pedidos que llegaron mientras corría.
    expect(calls).toHaveLength(2)
  })
})
