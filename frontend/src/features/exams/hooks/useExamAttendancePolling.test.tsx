import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { env } from '@/config/env'
import { ApiError } from '@/lib/api-client'
import { useExamAttendancePolling } from './useExamAttendancePolling'

// La espera de un 429 se guarda por sesión: cada prueba usa un actor nuevo para no heredarla.
let actor = { id_usuario: 'u-1' }

vi.mock('@/features/auth', () => ({ useAuth: () => ({ usuario: actor }) }))

const POLL = env.attendancePollIntervalMs

function setHidden(hidden: boolean) {
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden })
  document.dispatchEvent(new Event('visibilitychange'))
}

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

describe('useExamAttendancePolling', () => {
  const fetcher = vi.fn<(signal: AbortSignal) => Promise<string>>()

  beforeEach(() => {
    actor = { id_usuario: 'u-1' }
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] })
    fetcher.mockReset().mockResolvedValue('datos')
  })
  afterEach(() => {
    setHidden(false)
    vi.useRealTimers()
  })

  it('usa el intervalo configurado entre consultas', async () => {
    renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)
    expect(fetcher).toHaveBeenCalledTimes(1)

    await advance(POLL - 1)
    expect(fetcher).toHaveBeenCalledTimes(1)
    await advance(1)
    expect(fetcher).toHaveBeenCalledTimes(2)
  })

  it('no consulta mientras la pestaña está oculta y refresca una vez al volver a ser visible', async () => {
    renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)
    expect(fetcher).toHaveBeenCalledTimes(1)

    setHidden(true)
    await advance(POLL * 5)
    expect(fetcher).toHaveBeenCalledTimes(1)

    setHidden(false)
    await advance(0)
    expect(fetcher).toHaveBeenCalledTimes(2)
    await advance(POLL)
    expect(fetcher).toHaveBeenCalledTimes(3)
  })

  it('pausa también si la pestaña se oculta durante una consulta en curso', async () => {
    let resolve: (value: string) => void = () => undefined
    fetcher.mockImplementationOnce(() => new Promise((done) => { resolve = done }))
    renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)

    setHidden(true)
    await act(async () => { resolve('datos') })
    await advance(POLL * 3)
    expect(fetcher).toHaveBeenCalledTimes(1)

    setHidden(false)
    await advance(0)
    expect(fetcher).toHaveBeenCalledTimes(2)
  })

  it('no acumula consultas al alternar la visibilidad varias veces', async () => {
    renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)

    for (let i = 0; i < 3; i += 1) {
      setHidden(true)
      setHidden(false)
      await advance(0)
    }
    expect(fetcher).toHaveBeenCalledTimes(4)
    await advance(POLL)
    expect(fetcher).toHaveBeenCalledTimes(5)
  })

  it('al volver a ser visible respeta la espera de un 429 vigente', async () => {
    fetcher.mockResolvedValueOnce('datos')
      .mockRejectedValueOnce(new ApiError(429, 'Límite', {}, undefined, { retryAfter: 45 }))
    const { result } = renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)
    await advance(POLL)
    expect(result.current.notice).toMatch(/reintentando en 45 s/)

    setHidden(true)
    setHidden(false)
    await advance(0)
    expect(fetcher).toHaveBeenCalledTimes(2)
  })

  it('deja de escuchar la visibilidad al desmontar', async () => {
    const { unmount } = renderHook(() => useExamAttendancePolling(fetcher, 'detail', 'k'))
    await advance(0)
    unmount()

    setHidden(true)
    setHidden(false)
    await advance(POLL * 2)
    expect(fetcher).toHaveBeenCalledTimes(1)
  })
})
