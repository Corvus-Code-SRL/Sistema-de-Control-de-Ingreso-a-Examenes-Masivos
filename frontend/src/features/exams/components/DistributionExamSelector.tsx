import { FormSelect } from '@/components/common/FormSelect'
import { Card } from '@/components/ui/card'
import type { DistributionExamOption } from '../types/roomDistribution.types'
import { formatDate } from '../utils/eligibleListUtils'
import { DISTRIBUTION_MESSAGES } from '../utils/roomDistributionMessages'
import { Label } from '@/components/ui/label'

interface Props {
  exams: DistributionExamOption[]
  selectedId: number | null
  disabled: boolean
  onSelect: (id: number) => void
}

export function DistributionExamSelector({ exams, selectedId, disabled, onSelect }: Props) {
  return (
    <Card className="p-4">
      <div className="w-full max-w-2xl space-y-2">
        <Label htmlFor="distribution-exam">{DISTRIBUTION_MESSAGES.examLabel}</Label>
        <FormSelect id="distribution-exam" ariaLabel={DISTRIBUTION_MESSAGES.examLabel}
          value={selectedId === null ? '' : String(selectedId)} placeholder="Seleccione un examen"
          disabled={disabled} onValueChange={(value) => onSelect(Number(value))}
          options={exams.map((exam) => ({
            value: String(exam.id_examen),
            label: `${exam.nombre} · ${exam.materia?.nombre ?? 'Sin materia'} · ${formatDate(exam.fecha)} · ${exam.hora_inicio.slice(0, 5)}${exam.estado === 'EN_CURSO' ? ` · ${DISTRIBUTION_MESSAGES.inProgressSuffix}` : ''}`,
          }))}
        />
      </div>
    </Card>
  )
}
