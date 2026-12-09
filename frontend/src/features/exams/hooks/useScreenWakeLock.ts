import { useEffect } from 'react'

interface ScreenWakeLockSentinel {
  release: () => Promise<void>
}

interface NavigatorWithWakeLock {
  wakeLock?: { request: (type: 'screen') => Promise<ScreenWakeLockSentinel> }
}

/** Solo hay Wake Lock en HTTPS y en navegadores recientes; sin él, la pantalla se apaga como siempre. */
export function supportsScreenWakeLock(): boolean {
  return Boolean((navigator as NavigatorWithWakeLock).wakeLock)
}

/**
 * Evita que la pantalla se apague mientras `active`: con el celular dormido el navegador no puede hacer sonar la
 * alarma. El sistema suelta el bloqueo al cambiar de aplicación, así que se vuelve a pedir al regresar.
 */
export function useScreenWakeLock(active: boolean): void {
  useEffect(() => {
    const { wakeLock } = navigator as NavigatorWithWakeLock
    if (!active || !wakeLock) return

    let sentinel: ScreenWakeLockSentinel | null = null
    let cancelled = false
    let requesting = false

    async function acquire() {
      if (!wakeLock || requesting || document.visibilityState !== 'visible') return
      requesting = true
      try {
        await sentinel?.release()
        const next = await wakeLock.request('screen')
        if (cancelled) await next.release()
        else sentinel = next
      } catch { /* Ahorro de batería u otra restricción: se sigue sin el bloqueo. */ }
      requesting = false
    }

    const onVisible = () => { void acquire() }
    document.addEventListener('visibilitychange', onVisible)
    void acquire()

    return () => {
      cancelled = true
      document.removeEventListener('visibilitychange', onVisible)
      void sentinel?.release().catch(() => {})
    }
  }, [active])
}
