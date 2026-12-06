import { act, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { env } from '@/config/env'
import { ApiError } from '@/lib/api-client'
import { examAttendanceService } from '../services/examAttendanceService'
import type { ExamAttendanceSummary } from '../types/examAttendance.types'
import { ExamControlTotals } from './ExamControlTotals'

const summary = {
  id_examen: 7, estado: 'EN_CURSO', ambiente_asignado: '691A', incidencias_pendientes: 3,
  estadisticas: {
    total: 40, habilitados: 38, no_habilitados: 2, a_tiempo: 20, con_retraso: 5, pendientes: 15, ausentes: 0, expulsados: 1,
  },
} as ExamAttendanceSummary

const POLL = Math.max(5_000, env.attendancePollIntervalMs)

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

describe('HU-066: totales del ingreso en «Control del examen»', () => {
  beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] }))
  afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
  })

  it('muestra solo totales del ambiente propio, sin nómina ni enlaces', async () => {
    const get = vi.spyOn(examAttendanceService, 'getSummary').mockResolvedValue(summary)
    render(<ExamControlTotals examId={7} />)
    await advance(0)

    expect(screen.getByText('Su ambiente: 691A')).toBeInTheDocument()
    expect(screen.getAllByRole('term').map((node) => node.parentElement?.textContent))
      .toEqual(['A tiempo20', 'Con retraso5', 'Pendientes15', 'Incidencias pendientes3'])
    expect(screen.queryByRole('table')).not.toBeInTheDocument()
    expect(screen.queryByRole('link')).not.toBeInTheDocument()

    await advance(POLL - 1)
    expect(get).toHaveBeenCalledTimes(1)
    await advance(1)
    expect(get).toHaveBeenCalledTimes(2)
  })

  it('indica todos los ambientes y respeta el Retry-After', async () => {
    const get = vi.spyOn(examAttendanceService, 'getSummary')
      .mockResolvedValueOnce({ ...summary, ambiente_asignado: null })
      .mockRejectedValueOnce(new ApiError(429, 'Límite', {}, undefined, { retryAfter: 45 }))
      .mockResolvedValue(summary)
    render(<ExamControlTotals examId={7} />)
    await advance(0)
    expect(screen.getByText('Todos los ambientes')).toBeInTheDocument()

    await advance(POLL)
    expect(screen.getByText(/reintentando en 45 s/)).toBeInTheDocument()
    await advance(44_999)
    expect(get).toHaveBeenCalledTimes(2)
    await advance(1)
    expect(get).toHaveBeenCalledTimes(3)
  })
})
