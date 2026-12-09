/**
 * Sonido de las alarmas del examen (HU-038 y HU-047), con un único AudioContext para toda la aplicación.
 *
 * Los navegadores del celular solo dejan sonar si el contexto se activó con un gesto del usuario, y lo vuelven a
 * suspender al bloquear la pantalla o cambiar de aplicación (iOS lo deja en `interrupted`). Por eso se reanuda en
 * cada gesto y al volver a la pestaña. `playAlarm` informa si el sonido arrancó de verdad, para que quien avisa no
 * dé por reproducida una alerta que nadie oyó.
 */
export type AlarmAudioStatus = 'ready' | 'blocked' | 'unsupported'

export interface AlarmAudioSnapshot {
  status: AlarmAudioStatus
  /** Quién está sonando ahora; cada pantalla solo puede silenciar lo suyo. */
  owner: symbol | null
}

/** Safari expone esta API para sonar aunque el iPhone esté configurado como «ambiente». */
interface NavigatorWithAudioSession {
  audioSession?: { type: string }
}

const SEQUENCE_SECONDS = [0, 0.9, 1.8, 2.7, 3.6, 4.5]
const TONE_SECONDS = 0.4
const TONE_HZ = 659.25
const TONE_VOLUME = 0.16
const SOUND_SECONDS = SEQUENCE_SECONDS[SEQUENCE_SECONDS.length - 1] + TONE_SECONDS
/** Sin un gesto previo, `resume()` puede no resolverse nunca: no se espera más que esto. */
const RESUME_TIMEOUT_MS = 500
const VIBRATION_MS = [400, 500, 400, 500, 400, 500, 400]
const GESTURES = ['pointerup', 'touchend', 'keydown'] as const

let context: AudioContext | null = null
let tones: OscillatorNode[] = []
let envelope: GainNode | null = null
let endTimeout: number | undefined
let owner: symbol | null = null
let installations = 0
/** Dueños que pidieron silencio mientras su sonido todavía esperaba al navegador. */
const requests = new Map<symbol, number>()
const listeners = new Set<() => void>()
let snapshot: AlarmAudioSnapshot = { status: 'blocked', owner: null }

function currentStatus(): AlarmAudioStatus {
  if (!window.AudioContext) return 'unsupported'
  return context?.state === 'running' ? 'ready' : 'blocked'
}

/** useSyncExternalStore exige devolver el mismo objeto mientras nada cambie; él descarta los avisos repetidos. */
export function alarmAudioSnapshot(): AlarmAudioSnapshot {
  const status = currentStatus()
  if (status !== snapshot.status || owner !== snapshot.owner) snapshot = { status, owner }
  return snapshot
}

function publish() {
  listeners.forEach((listener) => listener())
}

export function subscribeAlarmAudio(listener: () => void): () => void {
  listeners.add(listener)
  return () => { listeners.delete(listener) }
}

function ensureContext(): AudioContext | null {
  if (!window.AudioContext) return null
  if (context && context.state !== 'closed') return context
  try {
    context = new AudioContext()
    context.onstatechange = publish
  } catch {
    context = null
  }
  return context
}

async function resume(audio: AudioContext): Promise<void> {
  // Cualquier estado distinto de `running` se reanuda, incluido el `interrupted` de iOS.
  if (audio.state === 'running') return
  let timeout: number | undefined
  try {
    await Promise.race([
      audio.resume(),
      new Promise<void>((resolve) => { timeout = window.setTimeout(resolve, RESUME_TIMEOUT_MS) }),
    ])
  } catch { /* El navegador restringe el audio. */ }
  window.clearTimeout(timeout)
}

/** Activa el audio; llamarlo dentro de un gesto del usuario. */
export async function unlockAlarmAudio(): Promise<void> {
  try {
    const session = (navigator as NavigatorWithAudioSession).audioSession
    if (session) session.type = 'playback'
  } catch { /* El navegador no permite cambiar la categoría. */ }
  const audio = ensureContext()
  if (audio) await resume(audio)
  publish()
}

/** Escucha gestos y regresos a la pestaña mientras alguien necesite la alarma. Devuelve cómo dejar de hacerlo. */
export function installAlarmAudio(): () => void {
  const unlock = () => { void unlockAlarmAudio() }
  const onVisible = () => {
    // Solo se reanuda lo que ya existía: crear el contexto sin un gesto no sirve.
    if (document.visibilityState === 'visible' && context) void resume(context).then(publish)
  }

  installations += 1
  if (installations === 1) {
    GESTURES.forEach((gesture) => window.addEventListener(gesture, unlock))
    document.addEventListener('visibilitychange', onVisible)
    removeListeners = () => {
      GESTURES.forEach((gesture) => window.removeEventListener(gesture, unlock))
      document.removeEventListener('visibilitychange', onVisible)
    }
  }

  return () => {
    installations -= 1
    if (installations === 0) removeListeners()
  }
}

let removeListeners = () => {}

function release() {
  window.clearTimeout(endTimeout)
  envelope?.disconnect()
  envelope = null
  for (const tone of tones) {
    try { tone.stop() } catch { /* El tono pudo haber terminado. */ }
    tone.disconnect()
  }
  tones = []
  owner = null
}

function vibrate(pattern: number | number[]) {
  // iOS no tiene vibración y algunos navegadores la rechazan sin un gesto previo.
  try { navigator.vibrate?.(pattern) } catch { /* Sin vibración. */ }
}

export function stopAlarm(requester: symbol): void {
  requests.set(requester, (requests.get(requester) ?? 0) + 1)
  if (owner !== requester) return
  release()
  vibrate(0)
  publish()
}

/** Hace sonar y vibrar la alarma. Devuelve `false` si el navegador no dejó que sonara. */
export async function playAlarm(requester: symbol): Promise<boolean> {
  const request = requests.get(requester) ?? 0
  vibrate(VIBRATION_MS)
  const audio = ensureContext()
  if (!audio) return false
  await resume(audio)
  if (audio.state !== 'running' || (requests.get(requester) ?? 0) !== request) {
    publish()
    return false
  }

  release()
  try {
    const output = audio.createGain()
    envelope = output
    output.connect(audio.destination)
    const start = audio.currentTime + 0.01

    for (const offset of SEQUENCE_SECONDS) {
      const at = start + offset
      const tone = audio.createOscillator()
      const gain = audio.createGain()
      tone.frequency.value = TONE_HZ
      tone.connect(gain).connect(output)
      gain.gain.setValueAtTime(0, at)
      gain.gain.linearRampToValueAtTime(TONE_VOLUME, at + 0.035)
      gain.gain.linearRampToValueAtTime(0, at + TONE_SECONDS)
      tones.push(tone)
      tone.start(at)
      tone.stop(at + TONE_SECONDS)
    }
  } catch {
    release()
    publish()
    return false
  }

  owner = requester
  endTimeout = window.setTimeout(() => {
    release()
    publish()
  }, Math.ceil((SOUND_SECONDS + 0.01) * 1000))
  publish()
  return true
}

/** Solo para las pruebas: olvida el contexto compartido. */
export function resetAlarmAudio(): void {
  release()
  removeListeners()
  removeListeners = () => {}
  installations = 0
  context = null
  requests.clear()
  snapshot = { status: 'blocked', owner: null }
}
