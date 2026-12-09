import { useEffect, useReducer } from 'react'
import type { ExamTimer } from '../services/examTimerService'
import { sleptMs, type ExamClockSync } from '../utils/examClock'

export const TIMER_WARNING_SECONDS = 10 * 60

export function formatExamTimer(seconds: number) {
  const hours = Math.floor(seconds / 3600)
  const minutes = Math.floor((seconds % 3600) / 60)
  return [hours, minutes, seconds % 60].map((part) => String(part).padStart(2, '0')).join(':')
}

/** Instante (reloj monótono) en que el cronómetro llega a cero; nunca después del fin oficial vigente. */
export function examTimerDeadline(timer: ExamTimer | undefined, clock: ExamClockSync | null): number {
  const endsAt = examTimerEndsAt(timer)
  return clock ? clock.sampledMonoMs + (endsAt - clock.serverNowMs) - sleptMs(clock) : NaN
}

export function examTimerEndsAt(timer: ExamTimer | undefined): number {
  return Math.min(Date.parse(timer?.cronometro_vence_en ?? ''), Date.parse(timer?.fin_permitido_en ?? ''))
}

export function useExamTimerRemaining(timer: ExamTimer | undefined, clock: ExamClockSync | null) {
  const [, renderTick] = useReducer((tick: number) => tick + 1, 0)
  const deadline = examTimerDeadline(timer, clock)

  useEffect(() => {
    if (!Number.isFinite(deadline)) return

    let timeout: number | undefined
    function schedule() {
      window.clearTimeout(timeout)
      const ms = deadline - performance.now()
      if (ms <= 0) return
      timeout = window.setTimeout(update, Math.ceil(ms - (Math.ceil(ms / 1000) - 1) * 1000))
    }
    function update() {
      renderTick()
      schedule()
    }

    schedule()
    document.addEventListener('visibilitychange', update)
    return () => {
      window.clearTimeout(timeout)
      document.removeEventListener('visibilitychange', update)
    }
  }, [deadline])

  return Number.isFinite(deadline) ? Math.max(0, Math.ceil((deadline - performance.now()) / 1000)) : null
}
