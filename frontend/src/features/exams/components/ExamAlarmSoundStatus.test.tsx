import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { stubAudioContext } from '@/test/fakeAudioContext'
import { resetAlarmAudio } from '../utils/alarmAudio'
import { ExamAlarmSoundStatus } from './ExamAlarmSoundStatus'

describe('estado del sonido de la alarma', () => {
  afterEach(() => {
    resetAlarmAudio()
    vi.unstubAllGlobals()
  })

  it('pasa a «activo» al probar el sonido', async () => {
    const audio = stubAudioContext()
    render(<ExamAlarmSoundStatus />)
    expect(screen.getByText('Sonido de alarma no garantizado')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Probar sonido' }))

    expect(await screen.findByText('Sonido de alarma activo')).toBeInTheDocument()
    await waitFor(() => expect(audio.tones).toBeGreaterThan(0))
    expect(screen.queryByText('El navegador no permitió reproducir el sonido.')).not.toBeInTheDocument()
  })

  it('avisa si el navegador no deja sonar', async () => {
    stubAudioContext({ allowed: false })
    render(<ExamAlarmSoundStatus />)

    fireEvent.click(screen.getByRole('button', { name: 'Probar sonido' }))

    expect(await screen.findByText('El navegador no permitió reproducir el sonido.')).toBeInTheDocument()
    expect(screen.getByText('Sonido de alarma no garantizado')).toBeInTheDocument()
  })

  it.each([
    [{ wakeLock: {} }, /La pantalla se mantendrá encendida/],
    [{}, /no puede mantener la pantalla encendida/],
  ])('explica qué pasará con la pantalla según el navegador (%#)', (navigatorStub, text) => {
    stubAudioContext()
    vi.stubGlobal('navigator', navigatorStub)

    render(<ExamAlarmSoundStatus />)

    expect(screen.getByText(text)).toBeInTheDocument()
  })
})
