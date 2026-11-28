import { CalendarPlus, CircleStop, RefreshCw } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { FormSelect } from '@/components/common/FormSelect'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { ExamStatusBadge } from '../components/ExamStatusBadge'
import { useExamSchedules } from '../hooks/useExamSchedules'
import { EXAM_STATUS, type OfficialExamSchedule } from '../types/exams.types'
import { formatDate } from '../utils/eligibleListUtils'
import { canManageExamSchedule, examSchedulePhase, formatScheduleTime, getSelectedExam } from '../utils/officialExamSchedule'

function SelectedExam({ exam }: { exam: OfficialExamSchedule }) {
  const { now, setAction } = useExamSchedules()
  const phase = examSchedulePhase(exam, now)
  const reference = exam.inicio_programado

  const start = reference
    ? formatScheduleTime(reference, reference)
    : exam.hora_inicio

  const end = exam.fin_programado_en
    ? formatScheduleTime(exam.fin_programado_en, reference)
    : exam.hora_fin

  const groups = exam.grupos ?? []

  return (
    <section
      aria-labelledby="finish-exam-title"
      className="rounded-xl border bg-card p-4 shadow-sm sm:p-6"
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0 space-y-1">
          <h2
            id="finish-exam-title"
            className="sciem-h2 break-words"
          >
            {exam.nombre_examen}
          </h2>

          <p className="text-sm text-muted-foreground">
            {[exam.materia?.nombre, exam.carrera?.nombre]
              .filter(Boolean)
              .join(' · ') || 'Examen'}
          </p>
        </div>

        <ExamStatusBadge status={exam.estado} />
      </div>

      <dl className="mt-5 grid grid-cols-1 gap-x-8 gap-y-5 border-y py-5 text-sm sm:grid-cols-2">
        <div>
          <dt className="text-muted-foreground">Fecha</dt>
          <dd className="mt-1 sciem-tnum font-medium">
            {exam.fecha ? (
              <time dateTime={exam.fecha}>
                {formatDate(exam.fecha)}
              </time>
            ) : '—'}
          </dd>
        </div>

        <div>
          <dt className="text-muted-foreground">
            {groups.length === 1
              ? 'Grupo asociado'
              : 'Grupos asociados'}
          </dt>

          <dd className="mt-1 font-medium">
            {groups.length > 0
              ? groups.map((group) => group.num_grupo).join(', ')
              : '—'}
          </dd>
        </div>

        <div>
          <dt className="text-muted-foreground">
            Horario programado original
          </dt>

          <dd className="mt-1 sciem-tnum font-medium">
            {start && end ? `${start}–${end}` : '—'}
          </dd>
        </div>

        {exam.horario_ampliado && (
          <div>
            <dt className="text-muted-foreground">
              Fin oficial vigente (ampliado)
            </dt>

            <dd className="mt-1 sciem-tnum font-medium">
              {formatScheduleTime(
                exam.fin_efectivo_en,
                reference
              )}
            </dd>
          </div>
        )}
      </dl>

      <div className="flex flex-col items-center gap-4 py-6 text-center">
        {phase === 'pending-close' && (
          <p
            role="status"
            className="text-sm text-muted-foreground"
          >
            El examen está pendiente de cierre automático.
          </p>
        )}

        {(phase === 'scheduled-end' ||
          phase === 'extended-end') && (
          <p className="text-sm text-muted-foreground">
            Cierre automático previsto a las{' '}
            {formatScheduleTime(
              exam.plazo_cierre_automatico_en,
              reference
            )}.
          </p>
        )}

        {canManageExamSchedule(exam, now, 'finish') && (
          <>
            <div className="flex w-full flex-col items-center justify-center gap-3 sm:flex-row">
              {canManageExamSchedule(
                exam,
                now,
                'extend'
              ) && (
                <Button
                  type="button"
                  variant="outline"
                  size="xl"
                  className="h-16 w-full gap-3 rounded-lg px-10 text-lg font-semibold sm:w-auto sm:min-w-[280px]"
                  onClick={(event) =>
                    setAction({
                      examId: exam.id_examen,
                      kind: 'extend',
                      trigger: event.currentTarget,
                    })
                  }
                >
                  <CalendarPlus className="size-6" aria-hidden="true" />
                  Ampliar tiempo
                </Button>
              )}

              <Button
                type="button"
                variant="danger"
                size="xl"
                className="h-16 w-full gap-3 rounded-lg px-10 text-lg font-semibold sm:w-auto sm:min-w-[280px]"
                onClick={(event) =>
                  setAction({
                    examId: exam.id_examen,
                    kind: 'finish',
                    trigger: event.currentTarget,
                  })
                }
              >
                <CircleStop
                  className="size-6"
                  aria-hidden="true"
                />
                Terminar examen
              </Button>
            </div>

            <p className="text-xs text-muted-foreground">
              Esta acción es irreversible.
            </p>
          </>
        )}
      </div>
    </section>
  )
}

export function FinishExamsPage() {
  const { exams, ready, error, reload } = useExamSchedules()
  const [search, setSearch] = useSearchParams()
  const candidates = exams.filter((exam) => exam.es_creador && exam.estado === EXAM_STATUS.EN_CURSO)
  const selected = getSelectedExam(candidates, search.get('exam'))

  return (
    <AppShell mobileTitle="Terminar examen" breadcrumbs={[{ label: 'Exámenes' }, { label: 'Terminar examen' }]}>
      <PageHeader title="Terminar examen" subtitle="Seleccione un examen en curso para consultar su horario y finalizarlo."
        actions={<Button type="button" variant="outline" onClick={reload}><RefreshCw aria-hidden="true" /> Actualizar</Button>} />
      {!ready && !error && <LoadingState rows={3} label="Cargando exámenes disponibles para finalizar" />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {ready && !selected && (
        <EmptyState icon={CircleStop} title="No tiene exámenes disponibles para finalizar"
          description="Sus exámenes en curso aparecerán aquí." />
      )}
      {ready && selected && (
        <div className="space-y-4">
          <Card className="p-4">
            <div className="w-full max-w-2xl space-y-2">
              <label htmlFor="finish-exam-select" className="sciem-label">Examen</label>
              <FormSelect id="finish-exam-select" ariaLabel="Examen" value={String(selected.id_examen)}
                placeholder="Seleccione un examen" onValueChange={(value) => setSearch({ exam: value }, { replace: true })}
                options={candidates.map((exam) => ({
                  value: String(exam.id_examen),
                  label: [exam.nombre_examen, exam.materia?.nombre, exam.fecha && formatDate(exam.fecha)].filter(Boolean).join(' · '),
                }))} />
            </div>
          </Card>
          <SelectedExam exam={selected} />
        </div>
      )}
    </AppShell>
  )
}
