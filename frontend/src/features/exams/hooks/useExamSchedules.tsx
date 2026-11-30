import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { env } from '@/config/env'
import { useCurrentUser } from '@/features/auth'
import { ApiError } from '@/lib/api-client'
import { throttleWaitSeconds } from '@/lib/throttle'
import { examsService } from '../services/examsService'
import { EXAM_STATUS, type OfficialExamSchedule } from '../types/exams.types'
import type { ExamClockSync } from '../utils/examClock'

type ScheduleAudience = 'teacher' | 'assistant'
type ScheduleAction = { examId: number; kind: 'finish' | 'extend'; trigger: HTMLElement | null }

interface ScheduleSnapshot {
  exams: OfficialExamSchedule[]
  clock: ExamClockSync | null
}

interface ScheduleContext extends ScheduleSnapshot {
  audience: ScheduleAudience
  sessionScope: string
  now: number
  ready: boolean
  error: ApiError | null
  reload: () => void
  accept: (exam: OfficialExamSchedule) => void
  action: ScheduleAction | null
  setAction: (action: ScheduleAction | null) => void
}

const ExamScheduleContext = createContext<ScheduleContext | null>(null)
const EMPTY_SNAPSHOT: ScheduleSnapshot = { exams: [], clock: null }

function serverNow(clock: ExamClockSync | null, monoNow: number): number {
  return clock ? clock.serverNowMs + Math.max(0, monoNow - clock.sampledMonoMs) : Number.NaN
}

export function ExamSchedulesProvider({ audience, sessionScope = audience, children }: {
  audience: ScheduleAudience
  sessionScope?: string
  children: ReactNode
}) {
  const current = useRef(EMPTY_SNAPSHOT)
  const revision = useRef(0)
  const requestRefresh = useRef(() => {})
  const [snapshot, setSnapshot] = useState(EMPTY_SNAPSHOT)
  const [monoNow, setMonoNow] = useState(() => performance.now())
  const [ready, setReady] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [action, setAction] = useState<ScheduleAction | null>(null)
  const { capabilities } = useCurrentUser()
  const canExtend = capabilities.includes('examenes.ampliar-horario')
  // Quien no ejerce la ampliación no recibe opciones: así ninguna pantalla ofrece una acción que el servidor rechaza.
  const exams = useMemo(
    () => canExtend ? snapshot.exams : snapshot.exams.map((exam) => ({ ...exam, opciones_ampliacion: [] })),
    [canExtend, snapshot.exams],
  )

  const publish = useCallback((exams: OfficialExamSchedule[], sample: number) => {
    const mono = performance.now()
    const previous = current.current
    const estimated = serverNow(previous.clock, mono)
    const clock = Number.isFinite(sample)
      ? { serverNowMs: Math.max(sample, Number.isFinite(estimated) ? estimated : sample), sampledMonoMs: mono }
      : previous.clock
    current.current = { exams, clock }
    setSnapshot(current.current)
    setMonoNow(mono)
  }, [])

  const reload = useCallback(() => requestRefresh.current(), [])
  const accept = useCallback((updated: OfficialExamSchedule) => {
    revision.current += 1
    const exams = current.current.exams.map((exam) => {
      if (exam.id_examen !== updated.id_examen || exam.estado === EXAM_STATUS.FINALIZADO) return exam
      return { ...exam, ...updated }
    })
    publish(exams, Date.parse(updated.hora_servidor_en ?? ''))
    reload()
  }, [publish, reload])

  useEffect(() => {
    const controller = new AbortController()
    let timeout: number | undefined
    let inFlight = false
    let requested = false
    let nextPoll = 0
    let retryAt = 0

    function schedule() {
      window.clearTimeout(timeout)
      if (controller.signal.aborted || document.hidden || inFlight) return
      const due = Math.max(retryAt, requested ? 0 : nextPoll)
      timeout = window.setTimeout(() => void refresh(), Math.max(0, Math.ceil(due - performance.now())))
    }

    async function refresh() {
      if (controller.signal.aborted || document.hidden || inFlight) return
      requested = false
      inFlight = true
      const requestedRevision = revision.current
      try {
        const rows = await (audience === 'assistant'
          ? examsService.listAssignedSchedules(controller.signal)
          : examsService.listTeacherSchedules(controller.signal))
        if (controller.signal.aborted || requestedRevision !== revision.current) return
        const latestSample = rows.reduce((latest, exam) => {
          const stamp = Date.parse(exam.hora_servidor_en ?? '')
          return Number.isFinite(stamp) ? Math.max(latest, stamp) : latest
        }, -Infinity)
        publish(rows, latestSample)
        setReady(true)
        setError(null)
      } catch (cause) {
        if (controller.signal.aborted || requestedRevision !== revision.current) return
        if (cause instanceof ApiError && (cause.isUnauthorized || cause.isForbidden)) {
          current.current = EMPTY_SNAPSHOT
          setSnapshot(EMPTY_SNAPSHOT)
          setReady(false)
        }
        if (cause instanceof ApiError && cause.isTooManyRequests) {
          const wait = Math.max(throttleWaitSeconds(cause), cause.retryAfter ?? 0)
          retryAt = performance.now() + wait * 1_000
        }
        setError(cause instanceof ApiError ? cause : new ApiError(0, 'No se pudo consultar el horario.'))
      } finally {
        inFlight = false
        const running = current.current.exams.some(({ estado }) => estado === EXAM_STATUS.EN_CURSO)
        nextPoll = performance.now() + (running ? env.examSchedulePollActiveMs : env.examSchedulePollInactiveMs)
        schedule()
      }
    }

    function request() {
      requested = true
      schedule()
    }

    requestRefresh.current = request
    void refresh()
    document.addEventListener('visibilitychange', request)
    window.addEventListener('focus', request)
    return () => {
      controller.abort()
      window.clearTimeout(timeout)
      requestRefresh.current = () => {}
      document.removeEventListener('visibilitychange', request)
      window.removeEventListener('focus', request)
    }
  }, [audience, publish])

  const now = serverNow(snapshot.clock, monoNow)
  useEffect(() => {
    if (!Number.isFinite(now)) return
    const milestones = snapshot.exams.filter(({ estado }) => estado === EXAM_STATUS.EN_CURSO).flatMap((exam) =>
      [Date.parse(exam.fin_efectivo_en ?? ''), Date.parse(exam.plazo_cierre_automatico_en ?? '')])
    const next = Math.min(...milestones.filter((time) => time > now))
    if (!Number.isFinite(next)) return
    const timer = window.setTimeout(
      () => setMonoNow(performance.now()), Math.min(2_147_483_647, Math.ceil(next - now)),
    )
    return () => window.clearTimeout(timer)
  }, [snapshot.exams, now])

  return <ExamScheduleContext.Provider value={{
    ...snapshot, exams, audience, sessionScope, now, ready, error, reload, accept, action, setAction,
  }}>
    {children}
  </ExamScheduleContext.Provider>
}

export function useExamSchedules() {
  const schedule = useContext(ExamScheduleContext)
  if (!schedule) throw new Error('El horario oficial requiere ExamSchedulesProvider.')
  return schedule
}

export function useOfficialExamSchedules() {
  return useContext(ExamScheduleContext)?.exams
}
