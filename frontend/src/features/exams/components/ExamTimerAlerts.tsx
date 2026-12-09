import { useEffect, useReducer, useRef, useState } from 'react'
import { examTimerDeadline, examTimerEndsAt } from '../hooks/useExamTimerRemaining'
import { useExamScheduleAudio } from '../hooks/useExamScheduleAudio'
import { useOfficialExamSchedules } from '../hooks/useExamSchedules'
import { useExamTimers } from '../hooks/useExamTimers'
import { useScreenWakeLock } from '../hooks/useScreenWakeLock'
import type { ExamTimer } from '../services/examTimerService'
import { LATE_NOTICE_MS, LATE_SOUND_MS, SAME_MOMENT_MS } from '../utils/alarmWindows'
import { ExamTimerExpiredNotice } from './ExamTimerExpiredNotice'

const MAX_REMEMBERED = 128

interface ExpiredTimer {
  key: string
  examId: number
  name: string
}

const alertKey = (timer: ExamTimer) => `${timer.id_examen}/CRONOMETRO/${timer.cronometro_vence_en}`

function readKeys(storageKey: string): string[] {
  try {
    const stored: unknown = JSON.parse(sessionStorage.getItem(storageKey) ?? '[]')
    return Array.isArray(stored) ? stored.filter((item): item is string => typeof item === 'string') : []
  } catch {
    return []
  }
}

function saveKeys(storageKey: string, keys: Iterable<string>) {
  try {
    sessionStorage.setItem(storageKey, JSON.stringify([...keys].slice(-MAX_REMEMBERED)))
  } catch { /* Almacenamiento no disponible. */ }
}

/**
 * Alarma de cada cronómetro que llega a cero (HU-038), con la tarjeta visible o no: sonido, vibración y un aviso
 * fijo en pantalla. Si el sonido no pudo arrancar se reintenta al activarse el audio o al volver a la pestaña.
 * Si coincide con un aviso oficial de horario (HU-047), avisa solo el oficial.
 */
export function ExamTimerAlerts({ sessionScope }: { sessionScope: string }) {
  const { timers, clock } = useExamTimers()
  const schedules = useOfficialExamSchedules()
  const { play, stop, playing, ready } = useExamScheduleAudio()
  const soundedKey = `sciem-exam-notices/${sessionScope}/audio-cronometro`
  const acknowledgedKey = `sciem-exam-notices/${sessionScope}/visto-cronometro`
  const sounded = useRef<Set<string> | null>(null)
  const attempting = useRef(new Set<string>())
  const [acknowledged, setAcknowledged] = useState(() => readKeys(acknowledgedKey))
  const [expired, setExpired] = useState<ExpiredTimer[]>([])
  const [returns, countReturn] = useReducer((count: number) => count + 1, 0)

  useScreenWakeLock(timers.some((timer) => examTimerDeadline(timer, clock) > performance.now()))

  useEffect(() => {
    function onVisibility() {
      if (document.visibilityState === 'visible') countReturn()
    }
    document.addEventListener('visibilitychange', onVisibility)
    return () => document.removeEventListener('visibilitychange', onVisibility)
  }, [])

  useEffect(() => {
    const done = sounded.current ?? new Set(readKeys(soundedKey))
    sounded.current = done

    function officialAnnounces(endsAt: number) {
      return (schedules ?? []).some((exam) => {
        const stamp = exam.estado === 'EN_CURSO' ? exam.fin_efectivo_en
          : exam.tipo_cierre === 'AUTOMATICO' ? exam.fin_real_en : null
        return Math.abs(Date.parse(stamp ?? '') - endsAt) <= SAME_MOMENT_MS
      })
    }

    function ring(timer: ExamTimer, deadline: number) {
      if (officialAnnounces(examTimerEndsAt(timer))) return
      const key = alertKey(timer)
      setExpired((current) => current.some((item) => item.key === key)
        ? current
        : [...current, { key, examId: timer.id_examen, name: timer.nombre_examen }])
      if (done.has(key) || attempting.current.has(key) || performance.now() - deadline > LATE_SOUND_MS) return

      attempting.current.add(key)
      void Promise.resolve(play()).then((started) => {
        attempting.current.delete(key)
        // Solo se da por reproducida si de verdad sonó.
        if (!started) return
        done.add(key)
        saveKeys(soundedKey, done)
      })
    }

    const pending = timers.flatMap((timer) => {
      const deadline = examTimerDeadline(timer, clock)
      const remaining = deadline - performance.now()
      if (!Number.isFinite(remaining) || remaining < -LATE_NOTICE_MS) return []

      return [window.setTimeout(() => ring(timer, deadline), Math.max(0, Math.ceil(remaining)))]
    })

    return () => pending.forEach((timeout) => window.clearTimeout(timeout))
  }, [timers, clock, schedules, soundedKey, play, ready, returns])

  // Un ajuste que mueve el vencimiento retira el aviso del cronómetro anterior.
  const visible = expired.filter((item) => !acknowledged.includes(item.key)
    && !timers.some((timer) => timer.id_examen === item.examId && alertKey(timer) !== item.key))

  if (visible.length === 0) return null

  function acknowledge() {
    stop()
    const next = [...acknowledged, ...visible.map(({ key }) => key)]
    saveKeys(acknowledgedKey, next)
    setAcknowledged(next)
  }

  return (
    <ExamTimerExpiredNotice examNames={visible.map(({ name }) => name)} playing={playing} onSilence={stop}
      onAcknowledge={acknowledge} />
  )
}
