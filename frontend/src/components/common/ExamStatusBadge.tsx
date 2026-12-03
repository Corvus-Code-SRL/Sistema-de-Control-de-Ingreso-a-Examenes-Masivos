import { Ban, CalendarClock, CheckCircle2, DoorOpen, PlaySquare } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import type { ExamStatus } from '@/types/exam.types'
import { Badge, type BadgeVariant } from '@/components/ui/badge'

const STATUS_STYLES: Record<ExamStatus, { label: string; icon: LucideIcon; variant: BadgeVariant }> = {
  PROGRAMADO: { label: 'Programado', icon: CalendarClock, variant: 'success' },
  EN_CURSO: { label: 'En curso', icon: PlaySquare, variant: 'info' },
  FINALIZADO: { label: 'Finalizado', icon: CheckCircle2, variant: 'neutral' },
  CANCELADO: { label: 'Cancelado', icon: Ban, variant: 'destructive' },
}

const ENTRY_OPEN_STYLE = { label: 'Ingreso abierto', icon: DoorOpen, variant: 'info' } as const

interface ExamStatusBadgeProps {
  status: ExamStatus
  /** Con el control de ingreso abierto, un examen PROGRAMADO se muestra como «Ingreso abierto». */
  entryOpen?: boolean
}

/** Estado del examen: siempre con icono y texto, el color nunca es lo único que lo distingue. */
export function ExamStatusBadge({ status, entryOpen = false }: ExamStatusBadgeProps) {
  const { label, icon: Icon, variant } = status === 'PROGRAMADO' && entryOpen
    ? ENTRY_OPEN_STYLE
    : STATUS_STYLES[status]

  return (
    <Badge variant={variant}>
      <Icon aria-hidden="true" />
      {label}
    </Badge>
  )
}
