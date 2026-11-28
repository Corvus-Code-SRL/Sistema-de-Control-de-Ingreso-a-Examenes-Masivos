import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { ApiError } from '@/lib/api-client'
import { useOfficialExamSchedules } from './useExamSchedules'
import { examTimerService, type ExamTimer, type ExamTimerDetail } from '../services/examTimerService'
import { EXAM_STATUS, type ExamStatus, type OfficialExamSchedule } from '../types/exams.types'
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

function isTerminal(state: ExamStatus): boolean {
  return state === EXAM_STATUS.FINALIZADO || state === EXAM_STATUS.CANCELADO
}

function applyOfficialSchedule(exam: ExamTimer, schedule?: OfficialExamSchedule): ExamTimer {
  if (!schedule) return exam
  if (isTerminal(schedule.estado)) return { ...exam, estado: schedule.estado }
  const end = schedule.fin_efectivo_en
  // Una lectura oficial anterior a la ampliación no reduce el límite que ya devolvió el cronómetro.
  if (schedule.horario_ampliado && end && Date.parse(end) > Date.parse(exam.fin_permitido_en ?? '')) {
    return { ...exam, fin_permitido_en: end }
  }
  return exam
}

export function ExamTimersProvider({ children }: { children: ReactNode }) {
  const officialExams = useOfficialExamSchedules()
  const officialById = useRef(new Map<number, OfficialExamSchedule>())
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
    const updated = applyOfficialSchedule(examen, officialById.current.get(examen.id_examen))
    if (updated.estado !== EXAM_STATUS.EN_CURSO
      || !knownExams.current.some(({ id_examen }) => id_examen === updated.id_examen)) return

    revision.current += 1
    const clock = sampleClock(hora_servidor_en)
    knownExams.current = knownExams.current.map((exam) => exam.id_examen === updated.id_examen
      ? { ...exam, ...updated }
      : exam)
    activeUntil.current = pollingDeadline(knownExams.current, clock)
    requestRefresh.current()
    setSnapshot((previous) => {
      // Una respuesta de escritura anterior al cierre puede llegar después del sondeo.
      if (!previous.exams.some(({ id_examen }) => id_examen === examen.id_examen)) return previous

      return {
        ...previous,
        exams: previous.exams.map((exam) => exam.id_examen === updated.id_examen ? { ...exam, ...updated } : exam),
        clock,
      }
    })
  }, [])

  useEffect(() => {
    if (!officialExams) return

    for (const schedule of officialExams) {
      const previous = officialById.current.get(schedule.id_examen)
      // Una respuesta tardía sigue excluida aunque el examen deje de aparecer en el listado oficial.
      if (previous && isTerminal(previous.estado)) continue
      if (isTerminal(schedule.estado) || schedule.horario_ampliado) {
        officialById.current.set(schedule.id_examen, schedule)
      }
    }

    const previous = knownExams.current
    const aligned = previous.map((exam) => applyOfficialSchedule(exam, officialById.current.get(exam.id_examen)))
    if (aligned.every((exam, index) => exam === previous[index])) return

    const exams = aligned.filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO)
    const closed = aligned.filter(({ estado }) => isTerminal(estado))
    knownExams.current = exams
    activeUntil.current = snapshot.clock ? pollingDeadline(exams, snapshot.clock) : 0
    setSnapshot((current) => ({ ...current, exams, closed: [...current.closed, ...closed] }))
  }, [officialExams, snapshot.clock])

  useEffect(() => {
    const controller = new AbortController()
    let timeout: number | undefined
    let nextCheckAt = 0
    let blockedUntil = 0
    let requested = false
    let inFlight = false
    let retryDelay = POLL_MS

    function schedule() {
      window.clearTimeout(timeout)
      if (controller.signal.aborted || document.hidden || inFlight) return
      if (!requested && activeUntil.current <= performance.now()) return
      const due = Math.max(blockedUntil, requested ? 0 : nextCheckAt)
      timeout = window.setTimeout(() => {
        if (requested || activeUntil.current > performance.now()) void refresh()
      }, Math.max(0, Math.ceil(due - performance.now())))
    }

    async function refresh() {
      if (controller.signal.aborted || document.hidden || inFlight) return
      requested = false
      inFlight = true
      const requestedRevision = revision.current
      let delay = POLL_MS

      try {
        const { examenes, hora_servidor_en } = await examTimerService.list(controller.signal)
        if (controller.signal.aborted) return
        if (requestedRevision !== revision.current) return

        const clock = sampleClock(hora_servidor_en)
        const exams = examenes.map((exam) => applyOfficialSchedule(exam, officialById.current.get(exam.id_examen)))
          .filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO)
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
        retryDelay = POLL_MS
      } catch (cause) {
        if (controller.signal.aborted) return
        if (cause instanceof ApiError && (cause.isUnauthorized || cause.isForbidden)) {
          setSnapshot(EMPTY_SNAPSHOT)
          setReady(false)
          activeUntil.current = 0
          knownExams.current = []
        }
        if (cause instanceof ApiError && cause.isTooManyRequests) {
          delay = Math.max(POLL_MS, Math.ceil(cause.retryAfter ?? 0) * 1000)
          blockedUntil = performance.now() + delay
        } else {
          delay = retryDelay
          retryDelay = Math.min(retryDelay * 2, MAX_RETRY_MS)
        }
        setError(activeUntil.current > performance.now()
          ? 'No se pudo actualizar el estado de los cronómetros. Se reintentará automáticamente.'
          : 'No se pudo actualizar el estado de los cronómetros. Vuelva a la pestaña para reintentar.')
      } finally {
        inFlight = false
        nextCheckAt = performance.now() + delay
        schedule()
      }
    }

    function request() {
      requested = true
      schedule()
    }
    function onVisible() {
      if (!document.hidden) request()
    }
    requestRefresh.current = request
    void refresh()
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('focus', onVisible)
    return () => {
      controller.abort()
      window.clearTimeout(timeout)
      requestRefresh.current = () => {}
      document.removeEventListener('visibilitychange', onVisible)
      window.removeEventListener('focus', onVisible)
    }
  }, [])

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
