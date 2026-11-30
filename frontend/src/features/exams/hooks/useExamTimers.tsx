import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { examTimerService, type ExamTimer, type ExamTimerDetail } from '../services/examTimerService'
import { EXAM_STATUS } from '../types/exams.types'
import type { ExamClockSync } from '../utils/examClock'

const POLL_MS = 15_000
const MAX_RETRY_MS = 30_000

interface TimerSnapshot {
  exams: ExamTimer[]
  closed: ExamTimer[]
  clock: ExamClockSync | null
}

interface ExamTimersValue extends TimerSnapshot {
  timers: ExamTimer[]
  ready: boolean
  error: string | null
  accept: (detail: ExamTimerDetail) => void
}

const EMPTY_SNAPSHOT: TimerSnapshot = { exams: [], closed: [], clock: null }
const ExamTimersContext = createContext<ExamTimersValue | null>(null)

function sampleClock(serverTime: string): ExamClockSync {
  return { serverNowMs: Date.parse(serverTime), sampledMonoMs: performance.now() }
}

function pollingDeadline(exams: ExamTimer[], clock: ExamClockSync): number {
  return Math.max(0, ...exams.map((exam) => clock.sampledMonoMs +
    Math.min(Date.parse(exam.cronometro_vence_en ?? ''), Date.parse(exam.fin_permitido_en ?? '')) - clock.serverNowMs)
    .filter(Number.isFinite))
}

export function ExamTimersProvider({ children }: { children: ReactNode }) {
  const [snapshot, setSnapshot] = useState(EMPTY_SNAPSHOT)
  const [ready, setReady] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const revision = useRef(0)
  const activeUntil = useRef(0)
  const knownExams = useRef<ExamTimer[]>([])
  const requestRefresh = useRef(() => {})
  const { key: locationKey } = useLocation()
  const previousLocation = useRef(locationKey)

  const accept = useCallback(({ examen, hora_servidor_en }: ExamTimerDetail) => {
    revision.current += 1
    const clock = sampleClock(hora_servidor_en)
    knownExams.current = knownExams.current.map((exam) => exam.id_examen === examen.id_examen ? examen : exam)
    activeUntil.current = pollingDeadline(knownExams.current, clock)
    requestRefresh.current()
    setSnapshot((previous) => {
      // Una respuesta de escritura anterior al cierre puede llegar después del sondeo.
      if (!previous.exams.some(({ id_examen }) => id_examen === examen.id_examen)) return previous

      return {
        ...previous,
        exams: previous.exams.map((exam) => exam.id_examen === examen.id_examen ? { ...exam, ...examen } : exam),
        clock,
      }
    })
  }, [])

  // Lo que sobrevive entre turnos del sondeo: la espera de un 429 y el retroceso tras un error.
  const blockedUntil = useRef(0)
  const retryDelay = useRef(POLL_MS)
  // Un turno pedido (inicio, foco, navegación, escritura) se atiende aunque haya que esperar un 429 antes.
  const requested = useRef(false)

  const { refreshNow } = usePolling(async (signal, trigger): Promise<PollStep> => {
    if (trigger !== 'interval') requested.current = true
    // Pasado el vencimiento de todos los cronómetros solo se consulta si alguien lo pide (navegar, foco, escritura).
    if (!requested.current && activeUntil.current <= performance.now()) return { stop: true }
    const wait = blockedUntil.current - performance.now()
    if (wait > 0) return { delayMs: Math.ceil(wait) }
    requested.current = false

    const requestedRevision = revision.current
    try {
      const { examenes, hora_servidor_en } = await examTimerService.list(signal)
      if (signal.aborted || requestedRevision !== revision.current) return undefined

      const clock = sampleClock(hora_servidor_en)
      const exams = examenes.filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO)
      knownExams.current = exams
      activeUntil.current = pollingDeadline(exams, clock)
      const ids = new Set(exams.map(({ id_examen }) => id_examen))
      setSnapshot((previous) => ({
        exams,
        closed: [...previous.closed, ...previous.exams.filter(({ id_examen }) => !ids.has(id_examen))]
          .filter(({ id_examen }) => !ids.has(id_examen)),
        clock,
      }))
      setReady(true)
      setError(null)
      retryDelay.current = POLL_MS
      return undefined
    } catch (cause) {
      if (signal.aborted) return undefined
      if (cause instanceof ApiError && (cause.isUnauthorized || cause.isForbidden)) {
        setSnapshot(EMPTY_SNAPSHOT)
        setReady(false)
        activeUntil.current = 0
        knownExams.current = []
      }
      let delay: number
      if (cause instanceof ApiError && cause.isTooManyRequests) {
        delay = Math.max(POLL_MS, Math.ceil(cause.retryAfter ?? 0) * 1000)
        blockedUntil.current = performance.now() + delay
      } else {
        delay = retryDelay.current
        retryDelay.current = Math.min(retryDelay.current * 2, MAX_RETRY_MS)
      }
      setError(activeUntil.current > performance.now()
        ? 'No se pudo actualizar el estado de los cronómetros. Se reintentará automáticamente.'
        : 'No se pudo actualizar el estado de los cronómetros. Vuelva a la pestaña para reintentar.')
      return { delayMs: delay }
    }
  }, { intervalMs: POLL_MS })

  useEffect(() => {
    requestRefresh.current = refreshNow
    window.addEventListener('focus', refreshNow)
    return () => {
      requestRefresh.current = () => {}
      window.removeEventListener('focus', refreshNow)
    }
  }, [refreshNow])

  useEffect(() => {
    if (previousLocation.current === locationKey) return
    previousLocation.current = locationKey
    requestRefresh.current()
  }, [locationKey])

  const timers = snapshot.exams.filter(({ cronometro_iniciado_en }) => cronometro_iniciado_en !== null)

  return <ExamTimersContext.Provider value={{ ...snapshot, timers, ready, error, accept }}>{children}</ExamTimersContext.Provider>
}

export function useExamTimers(): ExamTimersValue {
  const timers = useContext(ExamTimersContext)
  if (!timers) throw new Error('La vista de cronómetros requiere ExamTimersProvider.')
  return timers
}
