import { Cog, Timer } from 'lucide-react'
import type { AuditActor } from '../types/auditLog.types'
import { Badge } from '@/components/ui/badge'

interface ActorLabelProps {
  actor: AuditActor
}

/**
 * Autor de una operación. Una persona se muestra con su nombre, su código SIS y el rol con el que la hizo
 * (aunque hoy tenga otro); «Sistema» y «Automático» llevan icono y texto, nunca solo color.
 */
export function ActorLabel({ actor }: ActorLabelProps) {
  if (actor.tipo === 'automatico') {
    return (
      <Badge variant="brand">
        <Timer aria-hidden="true" />
        {actor.etiqueta}
      </Badge>
    )
  }

  if (actor.tipo === 'sistema') {
    return (
      <Badge variant="neutral">
        <Cog aria-hidden="true" />
        {actor.etiqueta}
      </Badge>
    )
  }

  return (
    <span className="block min-w-0">
      <span className="block truncate text-sm font-medium text-foreground">{actor.etiqueta}</span>
      {actor.cod_sis && <span className="sciem-tnum block text-xs text-muted-foreground">{actor.cod_sis}</span>}
      {actor.rol && <span className="block text-xs text-muted-foreground">como {actor.rol}</span>}
    </span>
  )
}
