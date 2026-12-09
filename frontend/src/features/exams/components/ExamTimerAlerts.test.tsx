import { act, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { ExamTimer } from '../services/examTimerService'
import { ExamTimerAlerts } from './ExamTimerAlerts'

const state = vi.hoisted(() => ({
  timers: [] as unknown[],
  clock: { serverNowMs: 0, sampledMonoMs: 0, sampledWallMs: 0 },
  play: vi.fn(),
  stop: vi.fn(),
  audioReady: true,
}))

vi.mock('../hooks/useExamTimers', () => ({ useExamTimers: () => ({ timers: state.timers, clock: state.clock }) }))
vi.mock('../hooks/useExamSchedules', () => ({ useOfficialExamSchedules: () => [] }))
vi.mock('../hooks/useExamScheduleAudio', () => ({
  useExamScheduleAudio: () => ({ play: state.play, stop: state.stop, playing: true, ready: state.audioReady }),
}))

const now = '2026-11-17T18:20:00Z'
const timer: ExamTimer = {
  id_examen: 7, nombre_examen: 'Álgebra', estado: 'EN_CURSO', fecha: '2026-11-17', hora_inicio: '14:00',
  hora_fin: '16:00', duracion: 120, fin_permitido_en: '2026-11-17T20:00:00Z',
  cronometro_iniciado_en: now, cronometro_vence_en: '2026-11-17T18:20:05Z',
}

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

const alerts = () => <ExamTimerAlerts sessionScope="docente-1" />
const notice = () => screen.queryByRole('alert')

describe('HU-038: la alarma llega aunque el celular la bloquee', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(new Date(now))
    state.clock = { serverNowMs: Date.parse(now), sampledMonoMs: performance.now(), sampledWallMs: Date.now() }
    state.timers = [timer]
    state.audioReady = true
    state.play.mockReset().mockResolvedValue(true)
    state.stop.mockReset()
  })

  afterEach(() => {
    vi.useRealTimers()
    sessionStorage.clear()
  })

  it('deja un aviso en pantalla hasta que se confirma, y no vuelve al recargar', async () => {
    const view = render(alerts())
    expect(notice()).not.toBeInTheDocument()
    await advance(5_000)
    expect(notice()).toHaveTextContent('Tiempo agotadoÁlgebra')
    await advance(10 * 60_000)
    expect(notice()).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Entendido' }))
    expect(notice()).not.toBeInTheDocument()
    expect(state.stop).toHaveBeenCalled()

    view.unmount()
    render(alerts())
    await advance(1_000)
    expect(notice()).not.toBeInTheDocument()
    expect(state.play).toHaveBeenCalledTimes(1)
  })

  it('permite silenciar sin cerrar el aviso', async () => {
    render(alerts())
    await advance(5_000)

    fireEvent.click(screen.getByRole('button', { name: 'Silenciar' }))

    expect(state.stop).toHaveBeenCalled()
    expect(notice()).toBeInTheDocument()
  })

  it('si el sonido no arrancó, reintenta cuando el audio queda activo y luego no repite', async () => {
    state.audioReady = false
    state.play.mockResolvedValue(false)
    const view = render(alerts())
    await advance(5_000)
    expect(state.play).toHaveBeenCalledTimes(1)

    state.audioReady = true
    state.play.mockResolvedValue(true)
    view.rerender(alerts())
    await advance(10)
    expect(state.play).toHaveBeenCalledTimes(2)

    state.audioReady = false
    view.rerender(alerts())
    await advance(10)
    expect(state.play).toHaveBeenCalledTimes(2)
  })

  it.each([
    ['dentro de los dos minutos', 90_000, 1],
    ['pasados los dos minutos', 5 * 60_000, 0],
  ])('al volver %s del vencimiento avisa en pantalla (sonidos: %#)', async (_, late, sounds) => {
    vi.setSystemTime(new Date(Date.parse(timer.cronometro_vence_en ?? '') + late))
    state.clock = { serverNowMs: Date.now(), sampledMonoMs: performance.now(), sampledWallMs: Date.now() }

    render(alerts())
    await advance(10)

    expect(notice()).toBeInTheDocument()
    expect(state.play).toHaveBeenCalledTimes(sounds)
  })

  it('recalcula desde la hora de fin si el reloj interno se detuvo con la pantalla bloqueada', async () => {
    render(alerts())
    // El dispositivo durmió un minuto: avanzó la hora, pero no el reloj monótono ni los temporizadores.
    vi.setSystemTime(Date.now() + 60_000)

    await act(async () => { document.dispatchEvent(new Event('visibilitychange')) })
    await advance(10)

    expect(notice()).toBeInTheDocument()
    expect(state.play).toHaveBeenCalledTimes(1)
  })

  it('pide mantener la pantalla encendida mientras corre y la suelta al agotarse', async () => {
    const release = vi.fn(async () => {})
    const request = vi.fn(async () => ({ release }))
    vi.stubGlobal('navigator', { wakeLock: { request } })

    render(alerts())
    await advance(10)
    expect(request).toHaveBeenCalledTimes(1)

    await advance(5_000)
    expect(release).toHaveBeenCalled()
    vi.unstubAllGlobals()
  })
})
