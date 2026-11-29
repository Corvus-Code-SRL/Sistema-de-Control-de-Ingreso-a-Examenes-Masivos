import { useParams, useSearchParams } from 'react-router-dom'
import { examDetailPath } from '@/features/exams'
import { groupExamsPath, groupIdFrom } from '@/features/groups'
import { AppShell } from '@/components/layout/AppShell'
import { PageHeader } from '@/components/common/PageHeader'
import { ExamAssistantsContent } from '../components/ExamAssistantsContent'

/**
 * Auxiliares del examen (HU-029, HU-09 y HU-067) en una sola página: habilitar auxiliares de grupo, asignarles
 * ambiente y crear auxiliares temporales.
 */
export function ExamAssistantsPage() {
  const { examId } = useParams<{ examId: string }>()
  const id = Number(examId)
  const [searchParams] = useSearchParams()
  const groupId = groupIdFrom(searchParams.get('grupo') ?? undefined)
  const backTo = examDetailPath(id, groupId ?? undefined)
  const validId = !!examId && /^[0-9]{1,9}$/.test(examId) && Number.isSafeInteger(id) && id > 0

  return (
    <AppShell
      mobileTitle="Auxiliares del examen"
      breadcrumbs={[
        groupId === null
          ? { label: 'Exámenes', to: '/examenes/programados' }
          : { label: 'Exámenes del grupo', to: groupExamsPath(groupId) },
        { label: 'Detalle', to: backTo },
        { label: 'Auxiliares' },
      ]}
    >
      <PageHeader
        title="Auxiliares del examen"
        subtitle={`Examen ${examId ?? ''}`}
        backTo={backTo}
        backLabel="Volver al examen"
      />

      {validId ? (
        <ExamAssistantsContent examId={id} />
      ) : (
        <p role="alert" className="text-sm text-danger">
          El identificador del examen no es válido.
        </p>
      )}
    </AppShell>
  )
}
