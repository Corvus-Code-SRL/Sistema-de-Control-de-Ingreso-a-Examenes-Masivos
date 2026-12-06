import { useCallback } from 'react'
import { Alert } from '@/components/ui/alert'
import { Card } from '@/components/ui/card'
import { LoadingState } from '@/components/common/LoadingState'
import { useExamAttendancePolling } from '../hooks/useExamAttendancePolling'
import { examAttendanceService } from '../services/examAttendanceService'

/** Solo totales del ingreso (HU-066), dentro del alcance que aplica el servidor: sin nómina ni enlaces. */
export function ExamControlTotals({ examId }: { examId: number }) {
  const fetcher = useCallback((signal: AbortSignal) => examAttendanceService.getSummary(examId, signal), [examId])
  const { data, error, notice } = useExamAttendancePolling(fetcher, 'detail', String(examId))
  const summary = data?.id_examen === examId ? data : null

  return (
    <Card className="p-4 sm:p-6">
      <section aria-labelledby="exam-totals-title" className="grid gap-4">
        <div>
          <h2 id="exam-totals-title" className="sciem-h2">Ingreso</h2>
          {summary && (
            <p className="text-sm text-muted-foreground">
              {summary.ambiente_asignado ? `Su ambiente: ${summary.ambiente_asignado}` : 'Todos los ambientes'}
            </p>
          )}
        </div>
        {notice && <Alert variant="warning">{notice}</Alert>}
        {error && <Alert variant="warning">{error.message}</Alert>}
        {!summary && !error && !notice && <LoadingState rows={1} label="Consultando totales" />}
        {summary && (
          <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            {([
              ['A tiempo', summary.estadisticas.a_tiempo],
              ['Con retraso', summary.estadisticas.con_retraso],
              ['Pendientes', summary.estadisticas.pendientes],
              ['Incidencias pendientes', summary.incidencias_pendientes],
            ] as const).map(([label, value]) => (
              <div key={label} className="rounded-lg border bg-sunken p-3">
                <dt className="text-sm text-muted-foreground">{label}</dt>
                <dd className="sciem-tnum mt-1 text-2xl font-semibold">{value}</dd>
              </div>
            ))}
          </dl>
        )}
      </section>
    </Card>
  )
}
