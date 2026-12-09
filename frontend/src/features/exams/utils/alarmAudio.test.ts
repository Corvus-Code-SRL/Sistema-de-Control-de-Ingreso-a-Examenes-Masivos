import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { stubAudioContext } from '@/test/fakeAudioContext'
import { alarmAudioSnapshot, installAlarmAudio, playAlarm, resetAlarmAudio, stopAlarm } from './alarmAudio'

const TONES_PER_ALARM = 6
const vibrate = vi.fn()

describe('sonido compartido de las alarmas', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.stubGlobal('navigator', { vibrate, audioSession: { type: 'auto' } })
    vibrate.mockClear()
  })

  afterEach(() => {
    resetAlarmAudio()
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  async function gesture(type = 'pointerup') {
    window.dispatchEvent(new Event(type))
    await vi.advanceTimersByTimeAsync(0)
  }

  it('suena, vibra y deja de figurar como sonando al terminar', async () => {
    const audio = stubAudioContext()
    const owner = Symbol()

    await expect(playAlarm(owner)).resolves.toBe(true)
    expect(audio.tones).toBe(TONES_PER_ALARM)
    expect(vibrate).toHaveBeenCalledWith(expect.any(Array))
    expect(alarmAudioSnapshot()).toEqual({ status: 'ready', owner })

    await vi.advanceTimersByTimeAsync(6_000)
    expect(alarmAudioSnapshot().owner).toBeNull()
  })

  it('informa que no sonó si el navegador todavía bloquea el audio', async () => {
    const audio = stubAudioContext({ allowed: false })

    const result = playAlarm(Symbol())
    await vi.advanceTimersByTimeAsync(0)

    await expect(result).resolves.toBe(false)
    expect(audio.tones).toBe(0)
    expect(alarmAudioSnapshot().status).toBe('blocked')
  })

  it('no espera para siempre un resume que nunca responde', async () => {
    const audio = stubAudioContext({ allowed: false })
    const uninstall = installAlarmAudio()
    await gesture()
    audio.contexts[0].resume.mockImplementation(() => new Promise<void>(() => {}))

    const result = playAlarm(Symbol())
    await vi.advanceTimersByTimeAsync(500)

    await expect(result).resolves.toBe(false)
    uninstall()
  })

  it.each(['pointerup', 'touchend', 'keydown'])('un gesto (%s) activa el audio con un único contexto', async (type) => {
    const audio = stubAudioContext()
    const first = installAlarmAudio()
    const second = installAlarmAudio()

    await gesture(type)

    expect(audio.contexts).toHaveLength(1)
    expect(alarmAudioSnapshot().status).toBe('ready')
    expect((navigator as unknown as { audioSession: { type: string } }).audioSession.type).toBe('playback')
    first()
    second()
  })

  it('reanuda el contexto interrumpido de iOS al volver a la pestaña', async () => {
    const audio = stubAudioContext()
    const uninstall = installAlarmAudio()
    await gesture()
    audio.contexts[0].setState('interrupted')

    document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(0)

    expect(audio.contexts[0].state).toBe('running')
    uninstall()
  })

  it('cada pantalla solo puede silenciar su propia alarma', async () => {
    stubAudioContext()
    const owner = Symbol()
    await playAlarm(owner)

    stopAlarm(Symbol())
    expect(alarmAudioSnapshot().owner).toBe(owner)

    stopAlarm(owner)
    expect(alarmAudioSnapshot().owner).toBeNull()
    expect(vibrate).toHaveBeenLastCalledWith(0)
  })

  it('silenciar mientras se espera al navegador cancela el sonido', async () => {
    const audio = stubAudioContext()
    const owner = Symbol()

    const result = playAlarm(owner)
    stopAlarm(owner)

    await expect(result).resolves.toBe(false)
    expect(audio.tones).toBe(0)
  })

  it('sin AudioContext avisa que no hay sonido', async () => {
    vi.stubGlobal('AudioContext', undefined)

    await expect(playAlarm(Symbol())).resolves.toBe(false)
    expect(alarmAudioSnapshot().status).toBe('unsupported')
  })
})
