import { vi } from 'vitest'

/**
 * AudioContext mínimo para jsdom. `allowed` imita la regla del navegador: `resume()` solo activa el audio después
 * de un gesto del usuario.
 */
export function stubAudioContext({ allowed = true, state = 'suspended' } = {}) {
  const audio = { allowed, tones: 0, contexts: [] as FakeAudioContext[] }

  const node = () => ({
    connect: (target: unknown) => target,
    disconnect: () => {},
  })

  class FakeAudioContext {
    state: string = state
    currentTime = 0
    destination = {}
    onstatechange: (() => void) | null = null

    constructor() {
      audio.contexts.push(this)
    }

    resume = vi.fn(async () => {
      if (!audio.allowed) return
      this.setState('running')
    })

    setState(next: string) {
      this.state = next
      this.onstatechange?.()
    }

    createGain() {
      return { ...node(), gain: { setValueAtTime: () => {}, linearRampToValueAtTime: () => {} } }
    }

    createOscillator() {
      return { ...node(), frequency: { value: 0 }, start: () => { audio.tones += 1 }, stop: () => {} }
    }
  }

  vi.stubGlobal('AudioContext', FakeAudioContext)
  return audio
}
