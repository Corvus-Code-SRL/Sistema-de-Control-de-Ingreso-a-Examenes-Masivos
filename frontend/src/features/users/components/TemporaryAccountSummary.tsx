import { TemporaryStateBadge } from '@/components/common/TemporaryStateBadge'
import { formatTemporaryExpiry } from '@/lib/temporaryAccount'
import type { TemporaryAccountInfo } from '../types/users.types'

interface TemporaryAccountSummaryProps {
  info: TemporaryAccountInfo
}

/** Examen, vencimiento y estado de una cuenta de auxiliar temporal, solo para leer (HU-067). */
export function TemporaryAccountSummary({ info }: TemporaryAccountSummaryProps) {
  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
      <TemporaryStateBadge state={info.estado} />
      <span>
        Examen: <span className="font-medium text-foreground">{info.nombre_examen}</span>
      </span>
      <span>
        Vence: <span className="font-medium text-foreground tabular-nums">{formatTemporaryExpiry(info.vence_en)}</span>
      </span>
      {info.motivo_fin_etiqueta && <span>{info.motivo_fin_etiqueta}</span>}
    </div>
  )
}
