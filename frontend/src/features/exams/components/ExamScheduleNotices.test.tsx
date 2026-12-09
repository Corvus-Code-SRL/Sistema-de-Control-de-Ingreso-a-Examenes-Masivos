import { act, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { OfficialExamSchedule } from '../types/exams.types'
import { ExamScheduleNotices } from './ExamScheduleNotices'

const end = Date.parse('2026-11-17T20:00:00Z')

const state = vi.hoisted(() => ({ now: 0, exams: [] as unknown[], play: vi.fn(), audioReady: true }))

vi.mock('../hooks/useExamSchedules', () => ({
  useExamSchedules: () => ({
    action: null, audience: 'assistant', sessionScope: 'auxiliar-1', exams: state.exams, now: state.now,
    reload: vi.fn(), accept: vi.fn(), setAction: vi.fn(),
  }),
}))
vi.mock('../hooks/useExamScheduleAudio', () => ({
  useExamScheduleAudio: () => ({ play: state.play, stop: stopSound, playing: false, ready: state.audioReady }),
}))

const stopSound = () => {}

const exam = {
  id_examen: 7,
  nombre_examen: 'Álgebra',
  estado: 'EN_CURSO',
  inicio_programado: '2026-11-17T18:00:00Z',
  fin_efectivo_en: new Date(end).toISOString(),
  plazo_cierre_automatico_en: new Date(end + 10 * 60_000).toISOString(),
  minutos_ampliacion: 0,
  opciones_ampliacion: [],
} as unknown as OfficialExamSchedule

const flush = () => act(async () => { await Promise.resolve() })

describe('HU-047: sonido del aviso de horario', () => {
  beforeEach(() => {
    state.exams = [exam]
    state.now = end
    state.audioReady = true
    state.play.mockReset().mockResolvedValue(true)
  })

  afterEach(() => sessionStorage.clear())

  it('reintenta si estaba bloqueado y, una vez que sonó, no repite al recargar', async () => {
    state.audioReady = false
    state.play.mockResolvedValue(false)
    const view = render(<ExamScheduleNotices />)
    await flush()
    expect(state.play).toHaveBeenCalledTimes(1)

    state.audioReady = true
    state.play.mockResolvedValue(true)
    view.rerender(<ExamScheduleNotices />)
    await flush()
    expect(state.play).toHaveBeenCalledTimes(2)

    view.unmount()
    render(<ExamScheduleNotices />)
    await flush()
    expect(state.play).toHaveBeenCalledTimes(2)
  })

  it.each([
    [90_000, 1],
    [3 * 60_000, 0],
  ])('con %i ms de retraso suena %i veces y el aviso se muestra igual', async (late, sounds) => {
    state.now = end + late

    render(<ExamScheduleNotices />)
    await flush()

    expect(screen.getByRole('dialog')).toHaveTextContent('Fin del horario del examen')
    expect(state.play).toHaveBeenCalledTimes(sounds)
  })
})
