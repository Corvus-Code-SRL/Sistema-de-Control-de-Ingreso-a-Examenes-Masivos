import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { MIN_POLL_INTERVAL_MS, usePolling, type PollStep } from './usePolling'

function setHidden(hidden: boolean) {
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden })
  document.dispatchEvent(new Event('visibilitychange'))
}

/** Deja correr los temporizadores vencidos y las promesas que encadenan. */
async function advance(ms: number) {
  await act(async () => {
    await vi.advanceTimersByTimeAsync(ms)
  })
}

describe('usePolling', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    setHidden(false)
  })

  afterEach(() => {
    vi.useRealTimers()
    setHidden(false)
  })

  it('consulta al montar y luego cada intervalo', async () => {
    const task = vi.fn(async () => undefined)
    renderHook(() => usePolling(task, { intervalMs: 3000 }))

    await advance(0)
    expect(task).toHaveBeenCalledTimes(1)

    await advance(2999)
    expect(task).toHaveBeenCalledTimes(1)
    await advance(1)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it('nunca superpone consultas: el siguiente turno se cuenta desde que terminó la anterior', async () => {
    let finish: () => void = () => undefined
    const task = vi.fn(() => new Promise<void>((resolve) => { finish = resolve }))
    renderHook(() => usePolling(task, { intervalMs: 3000 }))

    await advance(10_000)
    expect(task).toHaveBeenCalledTimes(1)

    finish()
    await advance(3000)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it(`no baja del mínimo de ${MIN_POLL_INTERVAL_MS} ms`, async () => {
    const task = vi.fn(async () => undefined)
    renderHook(() => usePolling(task, { intervalMs: 500 }))

    await advance(0)
    await advance(MIN_POLL_INTERVAL_MS - 1)
    expect(task).toHaveBeenCalledTimes(1)
    await advance(1)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it('el turno puede pedir otra espera (Retry-After, retroceso) o detenerse', async () => {
    const steps: PollStep[] = [{ delayMs: 10_000 }, { stop: true }]
    const task = vi.fn(async () => steps.shift())
    renderHook(() => usePolling(task, { intervalMs: 3000 }))

    await advance(0)
    await advance(9_999)
    expect(task).toHaveBeenCalledTimes(1)
    await advance(1)
    expect(task).toHaveBeenCalledTimes(2)

    await advance(60_000)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it('detenido, se reanuda al volver la pestaña o con refreshNow', async () => {
    const task = vi.fn(async (): Promise<PollStep> => ({ stop: true }))
    const { result } = renderHook(() => usePolling(task, { intervalMs: 3000 }))
    await advance(0)
    await advance(30_000)
    expect(task).toHaveBeenCalledTimes(1)

    act(() => { setHidden(true); setHidden(false) })
    await advance(0)
    expect(task).toHaveBeenCalledTimes(2)
    expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'visible')

    act(() => result.current.refreshNow())
    await advance(0)
    expect(task).toHaveBeenCalledTimes(3)
    expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'manual')
  })

  it('varios disparos seguidos se juntan en un solo turno, y uno durante una consulta se atiende al terminar', async () => {
    let finish: () => void = () => undefined
    const task = vi.fn((_signal: AbortSignal, trigger: string) =>
      trigger === 'start' ? new Promise<void>((resolve) => { finish = resolve }) : Promise.resolve())
    const { result } = renderHook(() => usePolling(task, { intervalMs: 3000 }))
    await advance(0)

    act(() => { result.current.refreshNow(); result.current.refreshNow() })
    await advance(0)
    expect(task).toHaveBeenCalledTimes(1)

    finish()
    await advance(0)
    expect(task).toHaveBeenCalledTimes(2)
    expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'manual')
  })

  it('un error del turno no corta el ciclo', async () => {
    const task = vi.fn(async () => { throw new Error('red') })
    renderHook(() => usePolling(task, { intervalMs: 3000 }))

    await advance(0)
    await advance(3000)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it('con la pestaña oculta se pausa y al volver consulta de inmediato', async () => {
    const task = vi.fn(async () => undefined)
    renderHook(() => usePolling(task, { intervalMs: 3000 }))
    await advance(0)

    setHidden(true)
    await advance(30_000)
    expect(task).toHaveBeenCalledTimes(1)

    act(() => setHidden(false))
    await advance(0)
    expect(task).toHaveBeenCalledTimes(2)
  })

  it('un turno que vence con la pestaña ya oculta no consulta, aunque no haya llegado el evento', async () => {
    const task = vi.fn(async () => undefined)
    renderHook(() => usePolling(task, { intervalMs: 3000 }))
    await advance(0)

    Object.defineProperty(document, 'hidden', { configurable: true, get: () => true })
    await advance(3000)
    expect(task).toHaveBeenCalledTimes(1)
  })

  it('deshabilitado no consulta, y al desmontar cancela la petición en curso', async () => {
    const signals: AbortSignal[] = []
    const task = vi.fn(async (signal: AbortSignal) => { signals.push(signal) })
    const { rerender, unmount } = renderHook(({ enabled }) => usePolling(task, { intervalMs: 3000, enabled }), {
      initialProps: { enabled: false },
    })

    await advance(10_000)
    expect(task).not.toHaveBeenCalled()

    rerender({ enabled: true })
    await advance(0)
    expect(task).toHaveBeenCalledTimes(1)

    unmount()
    expect(signals[0].aborted).toBe(true)
    await advance(10_000)
    expect(task).toHaveBeenCalledTimes(1)
  })

  it('sin `immediate` espera `initialDelayMs` antes del primer turno', async () => {
    const task = vi.fn(async () => undefined)
    renderHook(() => usePolling(task, { intervalMs: 3000, immediate: false, initialDelayMs: 300 }))

    await advance(299)
    expect(task).not.toHaveBeenCalled()
    await advance(1)
    expect(task).toHaveBeenCalledTimes(1)
  })

  it('usa siempre la última versión de la tarea sin reiniciar el ciclo', async () => {
    const first = vi.fn(async () => undefined)
    const second = vi.fn(async () => undefined)
    const { rerender } = renderHook(({ task }) => usePolling(task, { intervalMs: 3000 }), {
      initialProps: { task: first },
    })
    await advance(0)

    rerender({ task: second })
    await advance(3000)
    expect(first).toHaveBeenCalledTimes(1)
    expect(second).toHaveBeenCalledTimes(1)
  })
})
