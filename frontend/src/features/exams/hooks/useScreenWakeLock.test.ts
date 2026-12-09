import { act, renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { supportsScreenWakeLock, useScreenWakeLock } from './useScreenWakeLock'

function stubWakeLock() {
  const release = vi.fn(async () => {})
  const request = vi.fn(async () => ({ release }))
  vi.stubGlobal('navigator', { wakeLock: { request } })
  return { request, release }
}

const flush = () => act(async () => { await Promise.resolve() })

describe('pantalla encendida mientras corre el cronómetro', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('lo pide solo mientras está activo y lo suelta al terminar', async () => {
    const { request, release } = stubWakeLock()
    const view = renderHook(({ active }) => useScreenWakeLock(active), { initialProps: { active: false } })
    expect(request).not.toHaveBeenCalled()

    view.rerender({ active: true })
    await flush()
    expect(request).toHaveBeenCalledWith('screen')

    view.rerender({ active: false })
    await flush()
    expect(release).toHaveBeenCalled()
  })

  it('lo vuelve a pedir al regresar a la pestaña', async () => {
    const { request } = stubWakeLock()
    renderHook(() => useScreenWakeLock(true))
    await flush()

    document.dispatchEvent(new Event('visibilitychange'))
    await flush()
    await flush()

    expect(request).toHaveBeenCalledTimes(2)
  })

  it('sigue sin fallar si el navegador lo rechaza', async () => {
    const request = vi.fn(async () => { throw new Error('batería baja') })
    vi.stubGlobal('navigator', { wakeLock: { request } })

    renderHook(() => useScreenWakeLock(true))
    await flush()

    expect(request).toHaveBeenCalled()
  })

  it('sin soporte no hace nada', () => {
    vi.stubGlobal('navigator', {})

    expect(supportsScreenWakeLock()).toBe(false)
    expect(() => renderHook(() => useScreenWakeLock(true))).not.toThrow()
  })
})
