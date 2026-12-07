import { useEffect } from 'react'
import { CalendarPlus, CircleStop, RefreshCw } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { ExamStatusBadge } from '@/components/common/ExamStatusBadge'
import { FormSelect } from '@/components/common/FormSelect'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { useCurrentUser } from '@/features/auth'
import { ExamControlTotals } from '../components/ExamControlTotals'
import { ExamTimerPanel } from '../components/ExamTimerPanel'
import { useExamSchedules } from '../hooks/useExamSchedules'
import { useFinishPlacement } from '../hooks/useFinishPlacement'
import { EXAM_STATUS, type OfficialExamSchedule } from '../types/exams.types'
import { formatDate } from '../utils/eligibleListUtils'
import { canManageExamSchedule, examSchedulePhase, formatScheduleTime, getSelectedExam } from '../utils/officialExamSchedule'
import { saveChosenExam } from '../utils/timerPreferences'
import { cn } from '@/lib/utils'

const TITLE = 'Control del examen'

function ExamSummary({ exam }: { exam: OfficialExamSchedule }) {
  const reference = exam.inicio_programado
  const start = reference ? formatScheduleTime(reference, reference) : exam.hora_inicio
  const end = exam.fin_programado_en ? formatScheduleTime(exam.fin_programado_en, reference) : exam.hora_fin
  const groups = exam.grupos ?? []

  return (
    <Card className="h-full p-4 sm:p-6">
      <section aria-labelledby="exam-control-title" className="grid gap-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0 space-y-1">
            <h2 id="exam-control-title" className="sciem-h2 break-words">{exam.nombre_examen}</h2>
            <p className="text-sm text-muted-foreground">
              {[exam.materia?.nombre, exam.carrera?.nombre].filter(Boolean).join(' · ') || 'Examen'}
            </p>
          </div>
          <ExamStatusBadge status={exam.estado} />
        </div>

        <dl className="grid grid-cols-1 gap-x-8 gap-y-4 border-t pt-5 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-muted-foreground">Fecha</dt>
            <dd className="mt-1 sciem-tnum font-medium">
              {exam.fecha ? <time dateTime={exam.fecha}>{formatDate(exam.fecha)}</time> : '—'}
            </dd>
          </div>
          <div>
            <dt className="text-muted-foreground">{groups.length === 1 ? 'Grupo asociado' : 'Grupos asociados'}</dt>
            <dd className="mt-1 font-medium">
              {groups.length > 0 ? groups.map((group) => group.num_grupo).join(', ') : '—'}
            </dd>
          </div>
          <div>
            <dt className="text-muted-foreground">Horario programado original</dt>
            <dd className="mt-1 sciem-tnum font-medium">{start && end ? `${start}–${end}` : '—'}</dd>
          </div>
          {exam.horario_ampliado && (
            <div>
              <dt className="text-muted-foreground">Fin oficial vigente (ampliado)</dt>
              <dd className="mt-1 sciem-tnum font-medium">{formatScheduleTime(exam.fin_efectivo_en, reference)}</dd>
            </div>
          )}
          {exam.plazo_cierre_automatico_en && (
            <div>
              <dt className="text-muted-foreground">Cierre automático previsto</dt>
              <dd className="mt-1 sciem-tnum font-medium">
                {formatScheduleTime(exam.plazo_cierre_automatico_en, reference)}
              </dd>
            </div>
          )}
        </dl>
      </section>
    </Card>
  )
}

/** ¿Hay algo que mostrar de HU-047 para este examen? Lo comparten la tarjeta y la fila que la acompaña. */
function hasClosingControls(exam: OfficialExamSchedule, now: number): boolean {
  return canManageExamSchedule(exam, now, 'finish') || examSchedulePhase(exam, now) === 'pending-close'
}

/**
 * Terminar y ampliar (HU-047): solo el docente responsable, con las reglas y diálogos de siempre. Se dibuja una
 * sola vez: como tarjeta cuadrada a la derecha de los datos (`side`, escritorio) o como tarjeta al final (móvil).
 */
function ExamClosing({ exam, side }: { exam: OfficialExamSchedule; side: boolean }) {
  const { now, setAction } = useExamSchedules()
  const phase = examSchedulePhase(exam, now)
  const canFinish = canManageExamSchedule(exam, now, 'finish')
  if (!hasClosingControls(exam, now)) return null

  const controls = (
    <section aria-label="Finalización del examen" data-exam-closing
      className={cn('flex flex-col items-center text-center', side ? 'h-full w-full gap-2' : 'gap-4')}>
      {phase === 'pending-close' && (
        <p role="status" className="text-sm text-muted-foreground">El examen está pendiente de cierre automático.</p>
      )}
      {canFinish && (
        <>
          <div className={cn('flex gap-3', side ? 'w-full flex-1 flex-col' : 'w-full flex-col items-center justify-center sm:flex-row')}>
            {canManageExamSchedule(exam, now, 'extend') && !side && (
              <Button type="button" variant="outline" size="lg" className="w-full text-base sm:w-auto sm:min-w-64"
                onClick={(event) => setAction({ examId: exam.id_examen, kind: 'extend', trigger: event.currentTarget })}>
                <CalendarPlus aria-hidden="true" />
                Ampliar tiempo
              </Button>
            )}
            <Button type="button" variant="danger" size="lg"
              className={side ? 'h-auto w-full flex-1 flex-col gap-2 py-3 text-base' : 'w-full text-base sm:w-auto sm:min-w-64'}
              onClick={(event) => setAction({ examId: exam.id_examen, kind: 'finish', trigger: event.currentTarget })}>
              <CircleStop aria-hidden="true" className={side ? 'size-6' : undefined} />
              Terminar examen
            </Button>
          </div>
          <p className="text-xs text-muted-foreground">Esta acción es irreversible.</p>
          {canManageExamSchedule(exam, now, 'extend') && side && (
            <Button type="button" variant="secondary" size="lg" className="w-full"
              onClick={(event) => setAction({ examId: exam.id_examen, kind: 'extend', trigger: event.currentTarget })}>
              <CalendarPlus aria-hidden="true" />
              Ampliar tiempo
            </Button>
          )}
        </>
      )}
    </section>
  )

  return <Card className={cn('p-4', !side && 'sm:p-6', side && 'h-full justify-center')}>{controls}</Card>
}

/**
 * Control de un examen en curso: datos oficiales, totales del ingreso, cronómetro (HU-038) y finalización o
 * ampliación (HU-047). Cada sección aparece según el permiso propio; el servidor vuelve a comprobarlo.
 */
export function ExamControlPage() {
  const { exams, audience, ready, error, reload, now } = useExamSchedules()
  const { capabilities } = useCurrentUser()
  const [search, setSearch] = useSearchParams()
  const candidates = exams.filter((exam) => exam.estado === EXAM_STATUS.EN_CURSO)
  const requested = search.get('examen') ?? search.get('exam')
  const selected = getSelectedExam(candidates, requested)
  const assistant = audience === 'assistant'
  const owner = !assistant && selected?.es_creador === true
  const showTimer = assistant || (owner && capabilities.includes('examenes.controlar-tiempo'))
  const finishBeside = useFinishPlacement()

  // Los enlaces anteriores usaban ?exam=: se dejan en la forma ?examen=ID.
  useEffect(() => {
    const legacy = search.get('exam')
    if (legacy === null) return
    const next = new URLSearchParams(search)
    next.delete('exam')
    if (legacy && !next.has('examen')) next.set('examen', legacy)
    setSearch(next, { replace: true })
  }, [search, setSearch])

  const chosen = selected && String(selected.id_examen) === requested ? selected.id_examen : null
  useEffect(() => {
    if (chosen !== null) saveChosenExam(chosen)
  }, [chosen])

  return (
    <AppShell mobileTitle={TITLE} breadcrumbs={[{ label: 'Exámenes' }, { label: TITLE }]}>
      <PageHeader title={TITLE} subtitle="Seleccione un examen en curso para consultar su horario y controlarlo."
        actions={<Button type="button" variant="outline" onClick={reload}><RefreshCw aria-hidden="true" /> Actualizar</Button>} />
      {!ready && !error && <LoadingState rows={3} label="Cargando exámenes en curso" />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {ready && !selected && (
        <EmptyState icon={CircleStop} title="No tiene exámenes en curso"
          description="Sus exámenes en curso aparecerán aquí." />
      )}
      {ready && selected && (
        <div className="space-y-4">
          <Card className="p-4">
            <div className="w-full max-w-2xl space-y-2">
              <Label htmlFor="finish-exam-select">Examen</Label>
              <FormSelect id="finish-exam-select" ariaLabel="Examen" value={String(selected.id_examen)}
                placeholder="Seleccione un examen" onValueChange={(value) => setSearch({ examen: value }, { replace: true })}
                options={candidates.map((exam) => ({
                  value: String(exam.id_examen),
                  label: [exam.nombre_examen, exam.materia?.nombre, exam.fecha && formatDate(exam.fecha)].filter(Boolean).join(' · '),
                }))} />
            </div>
          </Card>
          {owner && finishBeside && hasClosingControls(selected, now) ? (
            <div className="flex items-stretch gap-4">
              <div className="min-w-0 flex-1"><ExamSummary exam={selected} /></div>
              <div className="w-56 shrink-0"><ExamClosing key={selected.id_examen} exam={selected} side /></div>
            </div>
          ) : (
            <ExamSummary exam={selected} />
          )}
          {capabilities.includes('examenes.consultar-seguimiento-ingreso') && (
            <ExamControlTotals examId={selected.id_examen} />
          )}
          {showTimer && <ExamTimerPanel key={selected.id_examen} examId={selected.id_examen} readOnly={assistant} />}
          {owner && !finishBeside && <ExamClosing key={selected.id_examen} exam={selected} side={false} />}
        </div>
      )}
    </AppShell>
  )
}
