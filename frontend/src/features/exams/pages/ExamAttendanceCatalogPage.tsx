import { ClipboardList } from 'lucide-react'
import { generatePath, Link } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { ExamStatusBadge } from '@/components/common/ExamStatusBadge'
import { EXAM_ATTENDANCE_DETAIL_PATH } from '../examAttendancePaths'
import { isAttendanceUnavailable, useExamAttendancePolling } from '../hooks/useExamAttendancePolling'
import { examAttendanceService } from '../services/examAttendanceService'
import { formatDate, formatTime } from '../utils/eligibleListUtils'

const TITLE = 'Seguimiento de ingreso'

export function ExamAttendanceCatalogPage() {
  const { data, error, notice, reload } = useExamAttendancePolling(examAttendanceService.listAttendanceExams, 'catalog')

  return (
    <AppShell mobileTitle={TITLE} breadcrumbs={[{ label: 'Exámenes' }, { label: TITLE }]}>
      <PageHeader title={TITLE} subtitle="Seleccione un examen para consultar el ingreso de sus estudiantes." />

      {(notice || (data && error)) && (
        <p role="status" className="rounded-lg border border-warn-border bg-warn-soft p-3 text-sm text-warn-fg">
          {notice ?? 'No se pudo actualizar el catálogo. Se reintentará automáticamente.'}
        </p>
      )}
      {!data && !error && !notice && <LoadingState rows={3} label="Cargando exámenes disponibles" />}
      {!data && error && <ErrorState error={error} onRetry={isAttendanceUnavailable(error) ? undefined : reload} />}
      {data && (data.length === 0 ? (
        <EmptyState
          icon={ClipboardList}
          title="No tiene exámenes con ingreso abierto ni en curso"
          description="Cuando haya un examen disponible para usted, aparecerá aquí."
        />
      ) : (
        <ul className="space-y-3" aria-label="Exámenes disponibles para seguimiento">
          {data.map((exam) => (
            <li key={exam.id_examen}>
              <article className="rounded-xl border bg-card p-4 shadow-sm">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <h2 className="sciem-h3 wrap-anywhere">{exam.nombre_examen}</h2>
                      <ExamStatusBadge status={exam.estado} entryOpen={Boolean(exam.ingreso_abierto_en)} />
                    </div>
                    {exam.materia && <p className="text-sm text-muted-foreground">{exam.materia.nombre}</p>}
                    <p className="text-sm text-muted-foreground">
                      {formatDate(exam.fecha)} · {formatTime(exam.hora_inicio)}
                      {exam.hora_fin && `–${formatTime(exam.hora_fin)}`}
                    </p>
                    <p className="text-sm text-muted-foreground">
                      Grupos: {exam.grupos.map((group) => group.num_grupo).join(', ') || 'Sin grupos'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                      Ambientes: {exam.ambientes.map((room) => room.nro_aula).join(', ') || 'Sin ambiente asignado'}
                    </p>
                  </div>
                  <Button asChild size="sm">
                    <Link
                      to={generatePath(EXAM_ATTENDANCE_DETAIL_PATH, { examId: String(exam.id_examen) })}
                      aria-label={`Consultar seguimiento de ${exam.nombre_examen}`}
                    >
                      Consultar seguimiento
                    </Link>
                  </Button>
                </div>
              </article>
            </li>
          ))}
        </ul>
      ))}
    </AppShell>
  )
}
