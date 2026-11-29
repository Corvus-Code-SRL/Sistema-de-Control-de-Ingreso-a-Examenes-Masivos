import { UserPlus } from 'lucide-react'
import { Button } from '@/components/ui/button'
import type { Assistant, ExamAssistant, ExamAssistantsData } from '../types/assistant.types'
import { AssistantClassroomRow } from './AssistantClassroomRow'

interface EnabledAssistantsSectionProps {
  data: ExamAssistantsData
  /** Usuario cuyo ambiente se está guardando, si hay uno. */
  savingUserId: string | null
  /** Hay otra operación (habilitar o quitar) en curso. */
  busy: boolean
  assignError: string | null
  lockedMessage: string | null
  onAssign: (assistant: ExamAssistant, classroomId: number) => void
  onRemove: (assistant: Pick<Assistant, 'id_usuario' | 'nombre_completo' | 'cod_sis'>) => void
}

/**
 * «Auxiliares habilitados» del examen: cada uno con su ambiente (HU-09) y, mientras el examen sea editable, con
 * «Quitar». Si el examen ya no es editable no se muestra ningún selector.
 */
export function EnabledAssistantsSection({
  data,
  savingUserId,
  busy,
  assignError,
  lockedMessage,
  onAssign,
  onRemove,
}: EnabledAssistantsSectionProps) {
  const unassigned =
    data.ambientes.length > 1 ? data.auxiliares.filter((assistant) => assistant.id_ambiente === null).length : 0
  const blocked = busy || savingUserId !== null

  return (
    <section className="rounded-xl border border-border-soft bg-surface p-5">
      <div className="mb-4 flex items-center gap-2">
        <UserPlus className="size-5" aria-hidden="true" />
        <div>
          <h2 className="sciem-h3">Auxiliares habilitados</h2>
          <p className="text-sm text-muted-foreground">
            {data.auxiliares.length} auxiliares habilitados para este examen.
          </p>
          {unassigned > 0 && (
            <p role="status" className="text-sm font-medium text-warn-fg">
              {unassigned === 1 ? '1 auxiliar sin ambiente' : `${unassigned} auxiliares sin ambiente`}
            </p>
          )}
        </div>
      </div>

      {(lockedMessage ?? assignError) && (
        <p role="alert" className="mb-3 rounded-lg border border-danger/20 bg-danger-soft p-3 text-sm text-danger-fg">
          {lockedMessage ?? assignError}
        </p>
      )}

      {data.auxiliares.length === 0 ? (
        <p className="text-sm text-muted-foreground">Todavía no hay auxiliares habilitados.</p>
      ) : (
        <ul>
          {data.auxiliares.map((assistant) => (
            <AssistantClassroomRow
              key={assistant.id_usuario}
              assistant={assistant}
              classrooms={data.ambientes}
              editable={data.editable}
              saving={savingUserId === assistant.id_usuario}
              disabled={blocked}
              onAssign={onAssign}
              actions={
                data.editable && (
                  <Button
                    variant="outline"
                    size="sm"
                    className="w-full sm:w-auto"
                    disabled={blocked}
                    onClick={() => onRemove(assistant)}
                  >
                    Quitar
                  </Button>
                )
              }
            />
          ))}
        </ul>
      )}
    </section>
  )
}
