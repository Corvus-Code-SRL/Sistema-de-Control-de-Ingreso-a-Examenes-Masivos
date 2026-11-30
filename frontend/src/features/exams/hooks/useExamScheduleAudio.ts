import { useCallback, useEffect, useRef, useState } from 'react'

const sequence = [0, 0.9, 1.8, 2.7, 3.6, 4.5]
const toneSeconds = 0.4
const soundSeconds = sequence[sequence.length - 1] + toneSeconds

/** Alertas breves del horario. El aviso visual funciona aunque el navegador bloquee el audio. */
export function useExamScheduleAudio() {
  const context = useRef<AudioContext | null>(null)
  const tones = useRef<OscillatorNode[]>([])
  const envelope = useRef<GainNode | null>(null)
  const timeout = useRef<number | undefined>(undefined)
  const [playing, setPlaying] = useState(false)

  const release = useCallback(() => {
    window.clearTimeout(timeout.current)
    envelope.current?.disconnect()
    envelope.current = null
    for (const tone of tones.current) {
      try { tone.stop() } catch { /* El tono pudo haber terminado. */ }
      tone.disconnect()
    }
    tones.current = []
  }, [])

  const stop = useCallback(() => {
    release()
    setPlaying(false)
  }, [release])

  useEffect(() => {
    function unlock() {
      try {
        if (!window.AudioContext) return
        const audio = context.current ?? new AudioContext()
        context.current = audio
        if (audio.state === 'suspended') void audio.resume().catch(() => {})
      } catch { /* El navegador restringe el audio. */ }
    }

    window.addEventListener('pointerup', unlock)
    window.addEventListener('keydown', unlock)
    return () => {
      window.removeEventListener('pointerup', unlock)
      window.removeEventListener('keydown', unlock)
      release()
      const audio = context.current
      context.current = null
      if (audio && audio.state !== 'closed') void audio.close().catch(() => {})
    }
  }, [release])

  const play = useCallback(() => {
    const audio = context.current
    if (!audio || audio.state !== 'running') return
    stop()
    try {
      const output = audio.createGain()
      envelope.current = output
      output.connect(audio.destination)
      const start = audio.currentTime + 0.01

      for (const offset of sequence) {
        const at = start + offset
        const tone = audio.createOscillator()
        const gain = audio.createGain()
        tone.frequency.value = 659.25
        tone.connect(gain).connect(output)
        gain.gain.setValueAtTime(0, at)
        gain.gain.linearRampToValueAtTime(0.16, at + 0.035)
        gain.gain.linearRampToValueAtTime(0, at + toneSeconds)
        tones.current.push(tone)
        tone.start(at)
        tone.stop(at + toneSeconds)
      }

      setPlaying(true)
      timeout.current = window.setTimeout(stop, Math.ceil((soundSeconds + 0.01) * 1000))
    } catch {
      stop()
    }
  }, [stop])

  return { playing, play, stop }
}
