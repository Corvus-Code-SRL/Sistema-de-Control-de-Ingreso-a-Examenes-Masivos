import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { useExamSchedules, useOfficialExamSchedules } from './useExamSchedules'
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
  return { serverNowMs: Date.parse(serverTime), sampledMonoMs: performance.now(), sampledWallMs: Date.now() }
}

function pollingDeadline(exams: ExamTimer[], clock: ExamClockSync): number {
  return Math.max(0, ...exams.map((exam) => clock.sampledMonoMs +
    Math.min(Date.parse(exam.cronometro_vence_en ?? ''), Date.parse(exam.fin_permitido_en ?? '')) - clock.serverNowMs)
    .filter(Number.isFinite))
}

function isTerminal(state: ExamStatus): boolean {
  return state === EXAM_STATUS.FINALIZADO || state === EXAM_STATUS.CANCELADO
}

/**
 * Solo el cierre oficial retira el cronómetro. La ampliación del horario no le suma minutos: mueve el límite,
 * que llega con el siguiente sondeo, y el docente decide si ajusta el tiempo concedido.
 */
function applyOfficialSchedule(exam: ExamTimer, schedule?: OfficialExamSchedule): ExamTimer {
  return schedule && isTerminal(schedule.estado) ? { ...exam, estado: schedule.estado } : exam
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
  const officialEnds = useRef<string | null>(null)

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

  // Una ampliación hecha en cualquier dispositivo, o un examen que empieza, llega por el horario oficial: se
  // vuelven a pedir los cronómetros aunque todos estén en cero y el sondeo se haya detenido.
  useEffect(() => {
    if (!officialExams?.length) return
    const ends = officialExams.filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO)
      .map(({ id_examen, fin_efectivo_en }) => `${id_examen}/${fin_efectivo_en ?? ''}`).sort().join()
    const previous = officialEnds.current
    officialEnds.current = ends
    if (previous !== null && previous !== ends) requestRefresh.current()
  }, [officialExams])

  useEffect(() => {
    if (!officialExams) return

    for (const schedule of officialExams) {
      const previous = officialById.current.get(schedule.id_examen)
      // Una respuesta tardía sigue excluida aunque el examen deje de aparecer en el listado oficial.
      if (previous && isTerminal(previous.estado)) continue
      if (isTerminal(schedule.estado)) {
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
      const rateLimited = cause instanceof ApiError && cause.isTooManyRequests
      let delay: number
      if (rateLimited) {
        delay = Math.max(POLL_MS, Math.ceil(cause.retryAfter ?? 0) * 1000)
        blockedUntil.current = performance.now() + delay
      } else {
        delay = retryDelay.current
        retryDelay.current = Math.min(retryDelay.current * 2, MAX_RETRY_MS)
      }
      setError(activeUntil.current > performance.now()
        ? 'No se pudo actualizar el estado de los cronómetros. Se reintentará automáticamente.'
        : 'No se pudo actualizar el estado de los cronómetros. Vuelva a la pestaña para reintentar.')
      // Un 429 es una espera del servidor que ningún disparo salta; el retroceso por error de red solo separa el ciclo.
      return rateLimited ? { retryAfterMs: delay } : { delayMs: delay }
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

function assistantTimer(exam: OfficialExamSchedule): ExamTimer {
  return {
    id_examen: exam.id_examen,
    nombre_examen: exam.nombre_examen,
    fecha: exam.fecha ?? '',
    hora_inicio: exam.hora_inicio ?? '',
    hora_fin: exam.hora_fin ?? null,
    duracion: exam.duracion ?? null,
    estado: exam.estado,
    materia: exam.materia ? { nombre: exam.materia.nombre } : null,
    fin_permitido_en: exam.fin_efectivo_en ?? null,
    cronometro_iniciado_en: exam.cronometro_iniciado_en ?? null,
    cronometro_vence_en: exam.cronometro_vence_en ?? null,
  }
}

/**
 * Cronómetros del auxiliar, de solo lectura: salen del horario oficial que ya se consulta, sin sondeo propio ni
 * acceso a los endpoints del docente.
 */
export function AssistantTimersProvider({ children }: { children: ReactNode }) {
  const { exams: schedules, clock, ready, error } = useExamSchedules()
  const exams = schedules.filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO).map(assistantTimer)
  const timers = exams.filter(({ cronometro_iniciado_en }) => cronometro_iniciado_en !== null)
  const value: ExamTimersValue = {
    exams,
    timers,
    closed: [],
    clock,
    ready,
    error: error ? 'No se pudo actualizar el estado de los cronómetros. Se reintentará automáticamente.' : null,
    accept: () => {},
  }

  return <ExamTimersContext.Provider value={value}>{children}</ExamTimersContext.Provider>
}

export function useExamTimers(): ExamTimersValue {
  const timers = useContext(ExamTimersContext)
  if (!timers) throw new Error('La vista de cronómetros requiere ExamTimersProvider.')
  return timers
}
