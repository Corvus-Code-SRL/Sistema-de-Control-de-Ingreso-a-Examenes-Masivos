import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { MIN_POLL_INTERVAL_MS, usePolling, type PollStep, type PollTrigger } from './usePolling'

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

  describe('espera que impone el servidor (retryAfterMs)', () => {
    it('volver a la pestaña durante un 429 no consulta antes del Retry-After', async () => {
      const steps: PollStep[] = [{ retryAfterMs: 30_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)

      act(() => { setHidden(true); setHidden(false) })
      await advance(29_999)
      expect(task).toHaveBeenCalledTimes(1)

      await advance(1)
      expect(task).toHaveBeenCalledTimes(2)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'visible')
    })

    it('refreshNow durante un 429 se difiere hasta el Retry-After', async () => {
      const steps: PollStep[] = [{ retryAfterMs: 30_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      const { result } = renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)

      act(() => result.current.refreshNow())
      await advance(29_999)
      expect(task).toHaveBeenCalledTimes(1)

      await advance(1)
      expect(task).toHaveBeenCalledTimes(2)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'manual')
    })

    it('un disparo que llega durante la consulta que recibe el 429 también espera', async () => {
      let finish: (step: PollStep) => void = () => undefined
      const task = vi.fn((_signal: AbortSignal, trigger: PollTrigger) =>
        trigger === 'start' ? new Promise<PollStep>((resolve) => { finish = resolve }) : Promise.resolve())
      const { result } = renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)

      act(() => result.current.refreshNow())
      finish({ retryAfterMs: 10_000 })
      await advance(9_999)
      expect(task).toHaveBeenCalledTimes(1)

      await advance(1)
      expect(task).toHaveBeenCalledTimes(2)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'manual')
    })

    it('pasada la espera, volver a la pestaña consulta de inmediato', async () => {
      const steps: PollStep[] = [{ retryAfterMs: 10_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)
      await advance(10_000)
      expect(task).toHaveBeenCalledTimes(2)

      act(() => { setHidden(true); setHidden(false) })
      await advance(0)
      expect(task).toHaveBeenCalledTimes(3)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'visible')
    })

    it('un cambio de intervalo no descarta la espera, pero un resetKey nuevo sí', async () => {
      const steps: PollStep[] = [{ retryAfterMs: 30_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      const { result, rerender } = renderHook(
        ({ intervalMs, resetKey }) => usePolling(task, { intervalMs, resetKey, immediate: false, initialDelayMs: 60_000 }),
        { initialProps: { intervalMs: 3000, resetKey: 'a' } },
      )
      act(() => result.current.refreshNow())
      await advance(0)
      expect(task).toHaveBeenCalledTimes(1)

      rerender({ intervalMs: 4000, resetKey: 'a' })
      act(() => { setHidden(true); setHidden(false) })
      await advance(29_999)
      expect(task).toHaveBeenCalledTimes(1)
      await advance(1)
      expect(task).toHaveBeenCalledTimes(2)

      steps.push({ retryAfterMs: 30_000 })
      act(() => result.current.refreshNow())
      await advance(0)
      expect(task).toHaveBeenCalledTimes(3)

      rerender({ intervalMs: 4000, resetKey: 'b' })
      act(() => result.current.refreshNow())
      await advance(0)
      expect(task).toHaveBeenCalledTimes(4)
    })
  })

  describe('retroceso con delayMs (error de red)', () => {
    it('volver a la pestaña y refreshNow consultan de inmediato, sin esperar el retroceso', async () => {
      const steps: PollStep[] = [{ delayMs: 30_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      const { result } = renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)
      expect(task).toHaveBeenCalledTimes(1)

      act(() => { setHidden(true); setHidden(false) })
      await advance(0)
      expect(task).toHaveBeenCalledTimes(2)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'visible')

      steps.push({ delayMs: 30_000 })
      act(() => result.current.refreshNow())
      await advance(0)
      expect(task).toHaveBeenCalledTimes(3)
      expect(task).toHaveBeenLastCalledWith(expect.any(AbortSignal), 'manual')
    })

    it('sigue separando solo el ciclo automático', async () => {
      const steps: PollStep[] = [{ delayMs: 30_000 }]
      const task = vi.fn(async (): Promise<PollStep> => steps.shift())
      renderHook(() => usePolling(task, { intervalMs: 3000 }))
      await advance(0)

      await advance(29_999)
      expect(task).toHaveBeenCalledTimes(1)
      await advance(1)
      expect(task).toHaveBeenCalledTimes(2)
    })
  })

  it('al cambiar resetKey cancela la consulta en curso, reinicia el ciclo y no aplica la respuesta vieja', async () => {
    const signals: AbortSignal[] = []
    const resolvers: Array<() => void> = []
    const applied: string[] = []
    const { rerender } = renderHook(
      ({ key }) => usePolling(async (signal) => {
        signals.push(signal)
        await new Promise<void>((resolve) => { resolvers.push(resolve) })
        if (!signal.aborted) applied.push(key)
      }, { intervalMs: 3000, resetKey: key }),
      { initialProps: { key: 'a' } },
    )
    await advance(0)
    expect(signals).toHaveLength(1)

    rerender({ key: 'b' })
    await advance(0)
    expect(signals).toHaveLength(2)
    expect(signals[0].aborted).toBe(true)
    expect(signals[1].aborted).toBe(false)

    // La respuesta de la consulta cancelada llega tarde: no debe aplicarse.
    resolvers[0]()
    resolvers[1]()
    await advance(0)
    expect(applied).toEqual(['b'])

    // El ciclo nuevo sigue su curso con el intervalo normal.
    await advance(3000)
    expect(signals).toHaveLength(3)
  })
})
