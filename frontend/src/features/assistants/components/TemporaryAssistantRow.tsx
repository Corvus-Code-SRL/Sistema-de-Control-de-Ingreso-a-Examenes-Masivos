import { TemporaryStateBadge } from '@/components/common/TemporaryStateBadge'
import { Button } from '@/components/ui/button'
import { TEMPORARY_ACCOUNT_STATE, formatTemporaryExpiry } from '@/lib/temporaryAccount'
import { DEACTIVATE_LABEL, REGENERATE_LABEL } from '../lib/temporaryAssistantTexts'
import type { TemporaryAssistant, TemporaryAssistantActionKind } from '../types/temporaryAssistant.types'

interface TemporaryAssistantRowProps {
  assistant: TemporaryAssistant
  /** Falso con el examen terminado: la fila se muestra sin acciones. */
  editable: boolean
  busy: boolean
  onAction: (kind: TemporaryAssistantActionKind, assistant: TemporaryAssistant) => void
}

/** Un auxiliar temporal: nombre, CI, código, ambiente, vencimiento y estado; con acciones mientras esté activo. */
export function TemporaryAssistantRow({ assistant, editable, busy, onAction }: TemporaryAssistantRowProps) {
  const canAct = editable && assistant.estado === TEMPORARY_ACCOUNT_STATE.ACTIVE

  return (
    <li
      className={
        'flex flex-col gap-3 border-b border-border-soft py-4 last:border-0 ' +
        'md:flex-row md:items-center md:justify-between'
      }
    >
      <div className="min-w-0 space-y-1">
        <div className="flex flex-wrap items-center gap-2">
          <p className="font-medium text-foreground">{assistant.nombre_completo}</p>
          <TemporaryStateBadge state={assistant.estado} />
        </div>

        <dl className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground">
          <Detail label="CI" value={assistant.ci} />
          <Detail label="Código" value={assistant.cod_sis} mono />
          <Detail label="Ambiente" value={assistant.ambiente?.nro_aula ?? 'Sin ambiente'} />
          <Detail label="Vence" value={formatTemporaryExpiry(assistant.vence_en)} />
        </dl>

        {assistant.motivo_fin_etiqueta && (
          <p className="text-sm text-muted-foreground">{assistant.motivo_fin_etiqueta}</p>
        )}
      </div>

      {canAct && (
        <div className="flex flex-wrap gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={busy}
            aria-label={`${REGENERATE_LABEL} de ${assistant.nombre_completo}`}
            onClick={() => onAction('regenerate', assistant)}
          >
            {REGENERATE_LABEL}
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={busy}
            aria-label={`${DEACTIVATE_LABEL} a ${assistant.nombre_completo}`}
            onClick={() => onAction('deactivate', assistant)}
          >
            {DEACTIVATE_LABEL}
          </Button>
        </div>
      )}
    </li>
  )
}

interface DetailProps {
  label: string
  value: string
  mono?: boolean
}

function Detail({ label, value, mono = false }: DetailProps) {
  return (
    <div className="flex gap-1">
      <dt>{label}:</dt>
      <dd className={mono ? 'font-mono text-foreground' : 'text-foreground'}>{value}</dd>
    </div>
  )
}
