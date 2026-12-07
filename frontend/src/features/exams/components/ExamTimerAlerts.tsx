import { useEffect, useRef } from 'react'
import { examTimerDeadline, examTimerEndsAt } from '../hooks/useExamTimerRemaining'
import { useExamScheduleAudio } from '../hooks/useExamScheduleAudio'
import { useOfficialExamSchedules } from '../hooks/useExamSchedules'
import { useExamTimers } from '../hooks/useExamTimers'

/** Margen en el que un vencimiento todavía suena y en el que se considera simultáneo a un aviso oficial. */
const FRESH_MS = 8_000
const MAX_PLAYED = 128

function readPlayed(key: string): string[] {
  try {
    const stored: unknown = JSON.parse(sessionStorage.getItem(key) ?? '[]')
    return Array.isArray(stored) ? stored.filter((item): item is string => typeof item === 'string') : []
  } catch {
    return []
  }
}

/**
 * Una alerta sonora por cada cronómetro que llega a cero (HU-038), con la tarjeta visible o no. Si coincide con
 * un aviso oficial de horario (HU-047), suena solo el oficial.
 */
export function ExamTimerAlerts({ sessionScope }: { sessionScope: string }) {
  const { timers, clock } = useExamTimers()
  const schedules = useOfficialExamSchedules()
  const { play } = useExamScheduleAudio()
  const storageKey = `sciem-exam-notices/${sessionScope}/audio-cronometro`
  const played = useRef<Set<string> | null>(null)

  useEffect(() => {
    const seen = played.current ?? new Set(readPlayed(storageKey))
    played.current = seen

    function officialSounds(endsAt: number) {
      return (schedules ?? []).some((exam) => {
        const stamp = exam.estado === 'EN_CURSO' ? exam.fin_efectivo_en
          : exam.tipo_cierre === 'AUTOMATICO' ? exam.fin_real_en : null
        return Math.abs(Date.parse(stamp ?? '') - endsAt) <= FRESH_MS
      })
    }

    const pending = timers.flatMap((timer) => {
      const key = `${timer.id_examen}/CRONOMETRO/${timer.cronometro_vence_en}`
      const remaining = examTimerDeadline(timer, clock) - performance.now()
      if (seen.has(key) || !Number.isFinite(remaining) || remaining < -FRESH_MS) return []

      return [window.setTimeout(() => {
        if (seen.has(key)) return
        seen.add(key)
        try {
          sessionStorage.setItem(storageKey, JSON.stringify([...seen].slice(-MAX_PLAYED)))
        } catch { /* Almacenamiento no disponible. */ }
        if (!officialSounds(examTimerEndsAt(timer))) play()
      }, Math.max(0, Math.ceil(remaining)))]
    })

    return () => pending.forEach((timeout) => window.clearTimeout(timeout))
  }, [timers, clock, schedules, storageKey, play])

  return null
}
