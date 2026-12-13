import { ClipboardList } from 'lucide-react'
import { Link, Navigate, useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { ExamStatusBadge } from '@/components/common/ExamStatusBadge'
import { examAttendancePath } from '../examAttendancePaths'
import { isAttendanceUnavailable, useExamAttendancePolling } from '../hooks/useExamAttendancePolling'
import { examAttendanceService } from '../services/examAttendanceService'
import { boundedAttendanceId } from '../utils/attendanceFilters'
import { formatDate, formatTime } from '../utils/eligibleListUtils'
import { Alert } from '@/components/ui/alert'

const TITLE = 'Seguimiento de ingreso'

/** Un enlace con ?examen=ID abre directamente ese examen. */
export function ExamAttendanceCatalogPage() {
  const [params] = useSearchParams()
  const examId = boundedAttendanceId(params.get('examen'))

  return examId === undefined ? <ExamAttendanceCatalog /> : <Navigate to={examAttendancePath(examId)} replace />
}

function ExamAttendanceCatalog() {
  const { data, error, notice, reload } = useExamAttendancePolling(examAttendanceService.listAttendanceExams, 'catalog')

  return (
    <AppShell mobileTitle={TITLE} breadcrumbs={[{ label: 'Exámenes' }, { label: TITLE }]}>
      <PageHeader title={TITLE} subtitle="Seleccione un examen para consultar el ingreso de sus estudiantes." />

      {(notice || (data && error)) && (
        <Alert variant="warning" role="status">
          {notice ?? 'No se pudo actualizar el catálogo. Se reintentará automáticamente.'}
        </Alert>
      )}
      {!data && !error && !notice && <LoadingState rows={3} label="Cargando exámenes disponibles" />}
      {!data && error && <ErrorState error={error} onRetry={isAttendanceUnavailable(error) ? undefined : reload} />}
      {data && (data.length === 0 ? (
        <EmptyState
          icon={ClipboardList}
          title="No tiene exámenes para consultar"
          description="Cuando haya un examen disponible para usted, aparecerá aquí."
        />
      ) : (
        <ul className="space-y-3" aria-label="Exámenes disponibles para seguimiento">
          {data.map((exam) => (
            <li key={exam.id_examen}>
              <article className="rounded-xl border bg-card p-4 shadow-sm">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                  <div className="min-w-0 space-y-1 sm:flex-1">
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
                  <Button asChild className="w-full sm:w-auto">
                    <Link
                      to={examAttendancePath(exam.id_examen)}
                      aria-label={`Consultar seguimiento de ${exam.nombre_examen}`}
                    >
                      <ClipboardList aria-hidden="true" />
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
