import { CheckCircle2, CircleSlash } from 'lucide-react'
import { Badge } from '@/components/ui/badge'

interface RecordStatusBadgeProps {
  /** Estado tal como lo envía el backend: `ACTIVO` o `INACTIVO`. */
  status: string
}

/** Estado de una materia o de un par: icono y texto, el color nunca es lo único que lo distingue. */
export function RecordStatusBadge({ status }: RecordStatusBadgeProps) {
  if (status === 'ACTIVO') {
    return (
      <Badge variant="success">
        <CheckCircle2 aria-hidden="true" />
        Activo
      </Badge>
    )
  }

  return (
    <Badge variant="warning">
      <CircleSlash aria-hidden="true" />
      Inactivo
    </Badge>
  )
}
