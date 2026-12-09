import { useState } from 'react'
import { Award } from 'lucide-react'
import { AppShell } from '@/components/layout/AppShell'
import { ConfirmDialog } from '@/components/common/ConfirmDialog'
import { PageHeader } from '@/components/common/PageHeader'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { ExamPagination } from '../components/ExamPagination'
import { ExamSelection } from '../components/ExamSelection'
import { ExamStudentFilters } from '../components/ExamStudentFilters'
import { STUDENT_BENEFIT_MESSAGES, STUDENT_BENEFIT_STATE_LABELS } from '../components/studentBenefitMessages'
import { useExamWorkspace } from '../hooks/useExamWorkspace'
import { useRegisterStudentBenefit } from '../hooks/useRegisterStudentBenefit'
import { studentBenefitService } from '../services/studentBenefitService'
import { formatWorkspaceTime, type WorkspaceStudent } from '../types/exam-workspace.types'

const fetchBenefitExams = (page: number, signal?: AbortSignal) => studentBenefitService.exams(page, signal)

/**
 * Acceso «Registrar estudiante con beneficio» del menú (HU-057): elige el examen En curso, busca a un estudiante
 * presente y, tras confirmar, le registra el beneficio. Cada estudiante tiene uno solo por examen.
 */
export function RegisterStudentBenefitPage() {
  return (
    <AppShell mobileTitle="Estudiante con beneficio"
      breadcrumbs={[{ label: 'Registrar estudiante con beneficio' }]}>
      <PageHeader title="Registrar estudiante con beneficio"
        subtitle="Beneficios de estudiantes presentes mientras el examen está en curso." />
      <ExamSelection fetchExams={fetchBenefitExams} selectId="benefit-exam" icon={Award}
        emptyTitle={STUDENT_BENEFIT_MESSAGES.emptyTitle}
        emptyDescription={STUDENT_BENEFIT_MESSAGES.emptyDescription}
        stateLabels={STUDENT_BENEFIT_STATE_LABELS} autoSelectSingle>
        {(examId) => <BenefitWorkspaceFilters key={examId} examId={examId} />}
      </ExamSelection>
    </AppShell>
  )
}

function BenefitWorkspaceFilters({ examId }: { examId: number }) {
  const [roomId, setRoomId] = useState<number | undefined>()
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  return <BenefitWorkspace key={`${examId}-${roomId ?? 'all'}-${search}-${page}`}
    examId={examId} roomId={roomId} search={search} page={page}
    onRoom={(value) => { setRoomId(value); setPage(1) }}
    onSearch={(value) => { setSearch(value); setPage(1) }} onPage={setPage} />
}

interface WorkspaceProps {
  examId: number
  roomId?: number
  search: string
  page: number
  onRoom: (value: number | undefined) => void
  onSearch: (value: string) => void
  onPage: (value: number) => void
}

function BenefitWorkspace({ examId, roomId, search, page, onRoom, onSearch, onPage }: WorkspaceProps) {
  const resource = useExamWorkspace(examId, roomId, search, page, studentBenefitService.workspace)
  const { register, pending } = useRegisterStudentBenefit()
  const [draft, setDraft] = useState(search)
  const [candidate, setCandidate] = useState<WorkspaceStudent | null>(null)
  const [message, setMessage] = useState('')

  async function confirm() {
    if (!candidate) return
    const result = await register(examId, candidate.id_estudiante)
    if (!result.ok && result.message === '') return
    setMessage(result.message)
    setCandidate(null)
    if (result.ok || result.stale) resource.reload()
  }

  const data = resource.data
  const effectiveRoom = data?.ambiente_control ?? roomId
  return <>
    {message && <p role="status" className="text-sm">{message}</p>}
    {resource.error && <ErrorState error={resource.error} onRetry={resource.reload} />}
    {!data && !resource.error && <LoadingState rows={3} label="Cargando estudiantes presentes" />}
    {data && <Card className="space-y-4 p-4">
      <ExamStudentFilters idPrefix="benefit" rooms={data.ambientes} controlRoom={data.ambiente_control}
        effectiveRoom={effectiveRoom} draft={draft} onDraft={setDraft} onRoom={onRoom} onSearch={onSearch} />
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-base font-semibold">Estudiantes presentes ({data.paginacion.total})</h2>
        <Button type="button" variant="outline" size="sm" onClick={resource.reload}>Actualizar</Button>
      </div>
      <p className="text-xs text-muted-foreground">
        {resource.error ? 'Datos sin actualizar desde' : 'Última actualización:'} {formatWorkspaceTime(data.hora_servidor)}
      </p>
      {!data.estudiantes.length && <p>{STUDENT_BENEFIT_MESSAGES.noStudents}</p>}
      <ul className="space-y-3" aria-label="Estudiantes presentes">
        {data.estudiantes.map((student) => <li key={student.id_estudiante}
          className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
          <div className="min-w-0 space-y-1 break-words">
            <p className="font-medium">{student.nombre_completo}</p>
            <p className="text-sm text-muted-foreground">{student.cod_sis} · Ambiente {student.ambiente.nro_aula}</p>
            <p className="text-sm">{student.estado_ingreso === 'CON_RETRASO' ? 'Presente con retraso' : 'Presente'}</p>
            {student.beneficio && <p className="text-sm font-medium text-ok-fg">
              Beneficio registrado a las {formatWorkspaceTime(student.beneficio.registrado_en)} por {student.beneficio.otorgante}
            </p>}
          </div>
          {!student.beneficio && <Button type="button" variant="outline" disabled={!!resource.error}
            onClick={() => { setMessage(''); setCandidate(student) }}>Registrar beneficio</Button>}
        </li>)}
      </ul>
      <ExamPagination page={data.paginacion.current_page} lastPage={data.paginacion.last_page}
        onChange={onPage} label="estudiantes" />
    </Card>}
    <ConfirmDialog open={candidate !== null} onOpenChange={(open) => { if (!open) setCandidate(null) }}
      title={STUDENT_BENEFIT_MESSAGES.confirmTitle} confirmLabel="Registrar" pendingLabel="Registrando…"
      pending={pending} icon={Award} onConfirm={() => { void confirm() }}
      description={candidate ? <p>
        ¿Registrar a <strong>{candidate.nombre_completo}</strong> ({candidate.cod_sis}) con beneficio?
      </p> : undefined}>
      <p className="text-muted-foreground">{STUDENT_BENEFIT_MESSAGES.confirmNote}</p>
    </ConfirmDialog>
  </>
}
