import { ClipboardList } from 'lucide-react'
import { useEffect } from 'react'
import { useParams, useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { StatePanel } from '@/components/common/StatePanel'
import { AppShell } from '@/components/layout/AppShell'
import { ApiError } from '@/lib/api-client'
import { ExamAttendanceRoster } from '../components/ExamAttendanceRoster'
import { ExamStatusBadge } from '@/components/common/ExamStatusBadge'
import { EXAM_ATTENDANCE_CATALOG_PATH } from '../examAttendancePaths'
import { isAttendanceUnavailable, useExamAttendancePolling } from '../hooks/useExamAttendancePolling'
import { examAttendanceService } from '../services/examAttendanceService'
import { attendanceFilters, boundedAttendanceId } from '../utils/attendanceFilters'
import { Alert } from '@/components/ui/alert'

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
  const [params, setParams] = useSearchParams()
  const filters = attendanceFilters(params)
  const query = JSON.stringify(filters)
  const { data, error, notice, isUpdating, reload } = useExamAttendancePolling(async (signal) => {
    const response = await examAttendanceService.getAttendance(examId, filters, signal)
    const { estado, ingreso_abierto_en } = response.data
    if (estado !== 'EN_CURSO' && estado !== 'FINALIZADO' && !(estado === 'PROGRAMADO' && ingreso_abierto_en)) {
      throw new ApiError(409, 'El examen ya no está disponible para el seguimiento de ingreso.')
    }
    return { filters, response }
  }, 'detail', query, filters.q)
  const exam = data?.response.data
  const resolvedPage = data?.response.meta.current_page
  const resolvedQuery = data && JSON.stringify({ ...data.filters, page: resolvedPage })
  const unavailable = error !== null && (error.status === 409 || error.isNotFound)

  // Conserva la página válida que entrega la API si el total se reduce durante el seguimiento.
  useEffect(() => {
    if (isUpdating || resolvedPage === undefined || resolvedPage === filters.page) return

    setParams((current) => {
      const next = new URLSearchParams(current)
      if (resolvedPage === 1) next.delete('page')
      else next.set('page', String(resolvedPage))
      return next
    }, { replace: true })
  }, [filters.page, isUpdating, resolvedPage, setParams])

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

      {(notice || (data && error)) && (
        <Alert variant="warning" role="status">
          {notice ?? 'No se pudo actualizar la nómina. Se reintentará automáticamente.'}
        </Alert>
      )}
      {exam?.estado === 'FINALIZADO' && (
        <Alert variant="info" role="status">El examen finalizó: el seguimiento es de solo lectura.</Alert>
      )}
      {unavailable ? (
        <StatePanel role="status" tone="neutral" icon={ClipboardList} title="La consulta del examen ha terminado">
          <p>{error.message}</p>
        </StatePanel>
      ) : data ? (
        <ExamAttendanceRoster detail={data.response} isUpdating={isUpdating && resolvedQuery !== query} />
      ) : error ? (
        <ErrorState error={error} onRetry={isAttendanceUnavailable(error) ? undefined : reload} />
      ) : !notice && <LoadingState rows={3} label="Cargando estudiantes del examen" />}
    </>
  )
}
