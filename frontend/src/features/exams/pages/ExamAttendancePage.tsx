import { ClipboardList } from 'lucide-react'
import { useParams, useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { ExamAttendanceRoster } from '../components/ExamAttendanceRoster'
import { ExamStatusBadge } from '../components/ExamStatusBadge'
import { EXAM_ATTENDANCE_CATALOG_PATH } from '../examAttendancePaths'
import { examAttendanceService } from '../services/examAttendanceService'
import { attendanceFilters, boundedAttendanceId } from '../utils/attendanceFilters'

const TITLE = 'Seguimiento de ingreso'

export function ExamAttendancePage() {
  const { examId } = useParams()
  const id = boundedAttendanceId(examId ?? null)

  return (
    <AppShell mobileTitle={TITLE} breadcrumbs={[
      { label: 'Exámenes' },
      { label: TITLE, to: EXAM_ATTENDANCE_CATALOG_PATH },
      { label: 'Estudiantes' },
    ]}>
      {id === undefined ? (
        <>
          <PageHeader title={TITLE} backTo={EXAM_ATTENDANCE_CATALOG_PATH} backLabel="Volver al catálogo" />
          <EmptyState icon={ClipboardList} title="Examen no disponible" description="Seleccione un examen del catálogo." />
        </>
      ) : <ExamAttendanceDetail key={id} examId={id} />}
    </AppShell>
  )
}

function ExamAttendanceDetail({ examId }: { examId: number }) {
  const [params] = useSearchParams()
  const filters = attendanceFilters(params)
  const query = JSON.stringify(filters)
  const { data, error, reload } = useAsyncResource(async (signal) => ({
    query,
    response: await examAttendanceService.getAttendance(examId, filters, signal),
  }), [query])
  const exam = error ? null : data?.response.data

  return (
    <>
      <PageHeader
        title={TITLE}
        backTo={EXAM_ATTENDANCE_CATALOG_PATH}
        backLabel="Volver al catálogo"
        subtitle={exam && (
          <div className="flex flex-wrap items-center gap-2">
            <span>{exam.nombre_examen}</span>
            <ExamStatusBadge status={exam.estado} entryOpen={Boolean(exam.ingreso_abierto_en)} />
            {exam.grupos.length > 0 && <span>Grupos: {exam.grupos.map((group) => group.num_grupo).join(', ')}</span>}
          </div>
        )}
      />

      {error ? (
        <ErrorState error={error} onRetry={error.isForbidden || error.isNotFound ? undefined : reload} />
      ) : data ? (
        <ExamAttendanceRoster detail={data.response} isUpdating={data.query !== query} />
      ) : <LoadingState rows={3} label="Cargando estudiantes del examen" />}
    </>
  )
}
