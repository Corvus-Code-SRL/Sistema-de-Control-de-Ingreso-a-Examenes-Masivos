import { useState } from 'react'
import { CalendarPlus, Plus } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { FormSelect } from '@/components/common/FormSelect'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { usePickableExams } from '../hooks/usePickableExams'
import { EXAM_STATUS, type Exam } from '../types/exams.types'
import type { ExamPickerConfig } from '../utils/examPickerConfigs'
import { formatDate, formatTime } from '../utils/eligibleListUtils'
import { Label } from '@/components/ui/label'

const PREPARATION_CRUMB = 'Preparación de exámenes'
const IN_PROGRESS_SUFFIX = 'En curso'
const NO_SUBJECT = 'Sin materia'

function optionLabel(exam: Exam): string {
  const parts = [
    exam.nombre_examen,
    exam.materia?.nombre ?? NO_SUBJECT,
    formatDate(exam.fecha),
    formatTime(exam.hora_inicio),
  ]

  if (exam.estado === EXAM_STATUS.EN_CURSO) parts.push(IN_PROGRESS_SUFFIX)

  return parts.join(' · ')
}

interface ExamPickerPageProps {
  config: ExamPickerConfig
}

/**
 * Selector de examen de las entradas del menú que necesitan uno («Habilitar auxiliar», «Editar examen»).
 *
 * Siempre se muestra, aunque haya un solo examen: la persona confirma cuál es antes de entrar. Qué exámenes se
 * ofrecen y a dónde lleva el elegido lo dicta la configuración, no la página.
 */
export function ExamPickerPage({ config }: ExamPickerPageProps) {
  const navigate = useNavigate()
  const { exams, isLoading, isEmpty, error, reload } = usePickableExams(config.states)
  const [selected, setSelected] = useState('')

  return (
    <AppShell
      mobileTitle={config.breadcrumb}
      breadcrumbs={[{ label: PREPARATION_CRUMB }, { label: config.breadcrumb }]}
    >
      <PageHeader title={config.title} subtitle={config.subtitle} />

      <Card className="p-4 sm:p-6">
        {isLoading && <LoadingState rows={2} label="Cargando sus exámenes" />}

        {!isLoading && error && <ErrorState error={error} onRetry={reload} />}

        {!isLoading && !error && isEmpty && (
          <EmptyState
            icon={CalendarPlus}
            title={config.emptyTitle}
            description={config.emptyDescription}
            action={
              <Button onClick={() => navigate('/examenes/nuevo')}>
                <Plus className="size-4" aria-hidden="true" />
                Registrar examen
              </Button>
            }
          />
        )}

        {!isLoading && !error && !isEmpty && (
          <form
            className="w-full max-w-2xl space-y-4"
            onSubmit={(event) => {
              event.preventDefault()
              if (selected !== '') navigate(config.destination(Number(selected)))
            }}
          >
            <div className="space-y-2">
              <Label htmlFor="exam-picker">
                {config.selectLabel}
              </Label>
              <FormSelect
                id="exam-picker"
                ariaLabel={config.selectLabel}
                value={selected}
                placeholder="Seleccione un examen"
                onValueChange={setSelected}
                options={exams.map((exam) => ({ value: String(exam.id_examen), label: optionLabel(exam) }))}
              />
            </div>

            <Button type="submit" disabled={selected === ''}>
              {config.submitLabel}
            </Button>
          </form>
        )}
      </Card>
    </AppShell>
  )
}
