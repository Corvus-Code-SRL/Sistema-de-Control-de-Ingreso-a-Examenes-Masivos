import { ShieldAlert } from 'lucide-react'
import { Badge } from '@/components/ui/badge'

interface FaultTypeBadgeProps {
  name: string
}

/** Tipo de falta de un registro: icono, texto y color; el color nunca es lo único que lo distingue. */
export function FaultTypeBadge({ name }: FaultTypeBadgeProps) {
  return (
    <Badge variant="destructive" className="max-w-full">
      <ShieldAlert aria-hidden="true" />
      <span className="truncate">{name}</span>
    </Badge>
  )
}
