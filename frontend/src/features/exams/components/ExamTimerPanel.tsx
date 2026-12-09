import { useEffect, useRef, useState } from 'react'
import { Clock, Minus, Plus } from 'lucide-react'
import { LoadingState } from '@/components/common/LoadingState'
import { NumberInput } from '@/components/common/NumberInput'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { ApiError } from '@/lib/api-client'
import { cn } from '@/lib/utils'
import { formatExamTimer, TIMER_WARNING_SECONDS, useExamTimerRemaining } from '../hooks/useExamTimerRemaining'
import { useExamTimers } from '../hooks/useExamTimers'
import { examTimerService, type ExamTimer } from '../services/examTimerService'
import { EXAM_STATUS } from '../types/exams.types'
import { formatScheduleTime } from '../utils/officialExamSchedule'
import { ExamAlarmSoundStatus } from './ExamAlarmSoundStatus'

const MINUTE_MS = 60_000
const MAX_MINUTES = 1439
const DEFAULT_ADJUSTMENT_MINUTES = '5'

function TimerBody({ exam, readOnly }: { exam: ExamTimer; readOnly: boolean }) {
  const { clock, ready, accept } = useExamTimers()
  const timer = exam.cronometro_iniciado_en === null ? undefined : exam
  const seconds = useExamTimerRemaining(timer, clock)
  const [minutes, setMinutes] = useState(String(exam.duracion ?? ''))
  const [adjusting, setAdjusting] = useState(false)
  const [checking, setChecking] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const requestRef = useRef<AbortController | null>(null)
  const seededRef = useRef(false)
  const duration = exam.duracion
  const limit = Date.parse(exam.fin_permitido_en ?? '')
  const limitSeconds = useExamTimerRemaining({ ...exam, cronometro_vence_en: exam.fin_permitido_en }, clock)
  const expired = limitSeconds === 0
  const canAdjust = timer && !expired && Number.isFinite(limit)
  // Minutos que todavía caben entre el vencimiento actual y el fin oficial (con su ampliación).
  const roomMinutes = timer ? Math.floor((limit - Date.parse(timer.cronometro_vence_en ?? '')) / MINUTE_MS) : 0
  const atLimit = Boolean(timer) && Number.isFinite(roomMinutes) && roomMinutes < 1
  const count = Number(minutes)
  const validMinutes = Number.isInteger(count) && count >= 1 && count <= MAX_MINUTES
  const configuring = !readOnly && (!timer || adjusting)

  useEffect(() => () => requestRef.current?.abort(), [])

  // Los minutos por defecto son los que quedan hasta el límite, sin pasar de la duración prevista: si el
  // docente empieza tarde, la duración completa no cabe. Se fija una sola vez, con la hora del servidor.
  useEffect(() => {
    if (readOnly || seededRef.current || timer || !clock || !duration || !Number.isFinite(limit)) return
    seededRef.current = true
    const available = Math.floor((limit - (clock.serverNowMs + performance.now() - clock.sampledMonoMs)) / MINUTE_MS)
    if (available >= 1 && available < duration) setMinutes(String(available))
  }, [readOnly, clock, timer, duration, limit])

  function openAdjustment() {
    if (!timer) return
    setMinutes(DEFAULT_ADJUSTMENT_MINUTES)
    setError(null)
    setAdjusting(true)
  }

  /** `start` inicia la cuenta; `1` y `-1` suman o restan los minutos escritos al vencimiento actual. */
  async function save(action: 'start' | 1 | -1) {
    if (requestRef.current || !ready || !validMinutes || expired || !configuring) return
    const adjusting = action !== 'start'

    const controller = new AbortController()
    requestRef.current = controller
    setChecking(true)
    setError(null)

    try {
      if (!adjusting) {
        const detail = await examTimerService.get(exam.id_examen, controller.signal)
        if (controller.signal.aborted) return
        const latest = detail.examen
        if (latest.estado !== EXAM_STATUS.EN_CURSO) {
          setError('El examen ya no está disponible para iniciar el cronómetro.')
          return
        }
        if (latest.cronometro_iniciado_en !== null) {
          accept(detail)
          return
        }

        const finish = latest.fin_permitido_en
        const availableMs = Date.parse(finish ?? '') - Date.parse(detail.hora_servidor_en)
        if (!finish || !Number.isFinite(availableMs)) {
          setError('No se pudo determinar la hora oficial de fin del examen.')
          return
        }
        if (availableMs <= 0) {
          setError('La hora oficial de fin ya pasó. No se puede iniciar el cronómetro.')
          return
        }
      }

      const result = action === 'start'
        ? await examTimerService.start(exam.id_examen, count, controller.signal)
        : await examTimerService.adjust(exam.id_examen, action * count, controller.signal)
      if (controller.signal.aborted) return
      accept(result)
      setAdjusting(false)
    } catch (cause) {
      if (controller.signal.aborted) return
      setError(cause instanceof ApiError && cause.status >= 400 && cause.status < 500
        ? cause.errors.minutos?.[0] ?? cause.errors.ajuste_minutos?.[0] ?? cause.message
        : 'No se pudo guardar el cronómetro. Intente nuevamente.')
    } finally {
      requestRef.current = null
      if (!controller.signal.aborted) setChecking(false)
    }
  }

  return (
    <>
      <div className="rounded-lg bg-sunken p-4 text-center">
        <p id="exam-time-remaining" className="text-sm text-muted-foreground">Tiempo restante</p>
        <p role="timer" aria-labelledby="exam-time-remaining"
          className={cn('sciem-tnum mt-1 text-4xl font-semibold', seconds === 0 && 'text-warn-fg')}>
          {seconds === null ? '—' : formatExamTimer(seconds)}
        </p>
        {!timer && readOnly && <p className="mt-2 text-sm text-muted-foreground">El cronómetro aún no fue iniciado.</p>}
        <div role="status">
          {seconds !== null && seconds <= TIMER_WARNING_SECONDS && (
            <p className="mt-3 rounded-lg border border-warn-border bg-warn-soft p-3 text-sm font-medium text-warn-fg">
              {seconds === 0 ? 'Tiempo agotado' : 'Quedan 10 minutos o menos.'}
            </p>
          )}
          {checking && <p className="mt-3 text-sm text-muted-foreground">Verificando el cronómetro…</p>}
        </div>
      </div>

      {configuring && (
        <div className="space-y-2 sm:max-w-sm">
          <Label htmlFor="exam-timer-minutes">{adjusting ? 'Minutos a sumar o restar' : 'Minutos concedidos'}</Label>
          <NumberInput id="exam-timer-minutes" label="minutos" suffix="min" min={1} max={MAX_MINUTES} value={minutes}
            disabled={checking || expired} onValueChange={setMinutes} />
          {adjusting && (
            <p className="text-sm text-muted-foreground">
              Se suman o restan al tiempo que hoy tiene el cronómetro. El límite oficial es{' '}
              {formatScheduleTime(exam.fin_permitido_en)}.
              {atLimit && ' Llegó al límite: para dar más tiempo, use «Ampliar horario».'}
            </p>
          )}
          <div className="flex flex-wrap gap-2">
            {adjusting ? (
              <>
                <Button type="button" disabled={!ready || !validMinutes || checking || expired || atLimit}
                  onClick={() => void save(1)}>
                  <Plus aria-hidden="true" />
                  Sumar minutos
                </Button>
                <Button type="button" variant="outline" disabled={!ready || !validMinutes || checking || expired}
                  onClick={() => void save(-1)}>
                  <Minus aria-hidden="true" />
                  Restar minutos
                </Button>
              </>
            ) : (
              <Button type="button" disabled={!ready || !validMinutes || checking || expired}
                onClick={() => void save('start')}>
                <Clock aria-hidden="true" />
                Iniciar cronómetro
              </Button>
            )}
            {adjusting && (
              <Button type="button" variant="outline" disabled={checking} onClick={() => {
                setError(null)
                setAdjusting(false)
              }}>Cancelar</Button>
            )}
          </div>
        </div>
      )}
      {!readOnly && expired && (
        <p role="status" className="text-sm text-warn-fg">La hora final permitida ya pasó. No se puede iniciar ni ajustar el cronómetro.</p>
      )}
      {!readOnly && canAdjust && !adjusting && (
        <Button type="button" variant="outline" className="justify-self-start" onClick={openAdjustment}>Ajustar tiempo</Button>
      )}
      {error && <p role="alert" className="text-sm text-danger-fg">{error}</p>}
    </>
  )
}

/** Cronómetro de «Control del examen» (HU-038): el dueño lo opera; el auxiliar solo lo lee. */
export function ExamTimerPanel({ examId, readOnly }: { examId: number; readOnly: boolean }) {
  const { exams, ready, error } = useExamTimers()
  const exam = exams.find(({ id_examen }) => id_examen === examId)

  return (
    <Card className="p-4 sm:p-6">
      <section aria-labelledby="exam-timer-title" className="grid gap-4">
        <h2 id="exam-timer-title" className="sciem-h2">Cronómetro</h2>
        {error && <p role="alert" className="text-sm text-warn-fg">{error}</p>}
        {exam ? <TimerBody key={exam.id_examen} exam={exam} readOnly={readOnly} />
          : ready ? <p className="text-sm text-muted-foreground">El cronómetro aún no está disponible.</p>
            : !error && <LoadingState rows={1} label="Recuperando cronómetros" />}
        {exam && <ExamAlarmSoundStatus />}
      </section>
    </Card>
  )
}
