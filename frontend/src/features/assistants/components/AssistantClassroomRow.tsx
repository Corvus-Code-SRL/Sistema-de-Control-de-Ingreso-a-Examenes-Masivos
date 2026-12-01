import type { ReactNode } from 'react'
import { AlertTriangle, DoorOpen, Loader2 } from 'lucide-react'
import { FormSelect } from '@/components/common/FormSelect'
import type { ExamAssistant, ExamClassroom } from '../types/assistant.types'

const MISSING_BADGE_CLASS =
  'inline-flex items-center gap-1 rounded-full bg-warn-soft px-2 py-0.5 text-xs font-medium text-warn-fg'

interface AssistantClassroomRowProps {
  assistant: ExamAssistant
  classrooms: ExamClassroom[]
  /** Si el examen permite cambiar el ambiente; si no, la fila es de solo lectura y no muestra selector. */
  editable: boolean
  /** Este auxiliar se está guardando: su selector queda bloqueado y muestra el indicador. */
  saving: boolean
  /** Bloqueo general (otra operación en curso). */
  disabled: boolean
  onAssign: (assistant: ExamAssistant, classroomId: number) => void
  /** Acciones de la fila, como «Quitar». */
  actions?: ReactNode
}

/**
 * Un auxiliar habilitado con el ambiente donde controla el ingreso (HU-09).
 *
 * Con un solo ambiente en el examen el selector aparece preseleccionado y bloqueado: el control de ingreso ya
 * usa ese ambiente. En móvil el nombre, el selector y las acciones se apilan para no desbordar la fila.
 */
export function AssistantClassroomRow({
  assistant,
  classrooms,
  editable,
  saving,
  disabled,
  onAssign,
  actions,
}: AssistantClassroomRowProps) {
  const singleRoom = classrooms.length === 1 ? classrooms[0] : null
  const currentId = assistant.id_ambiente ?? singleRoom?.id_ambiente ?? null
  const currentRoom = assistant.ambiente ?? singleRoom
  const missing = currentId === null

  return (
    <li className="flex flex-col gap-3 border-b border-border-soft py-3 last:border-0 sm:flex-row sm:items-center">
      <div className="min-w-0 flex-1 space-y-1">
        <p className="text-sm font-medium break-words text-foreground">{assistant.nombre_completo}</p>

        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span className="text-sm text-muted-foreground tabular-nums">SIS: {assistant.cod_sis}</span>

          {missing && (
            <span className={MISSING_BADGE_CLASS}>
              <AlertTriangle className="size-3" aria-hidden="true" />
              Sin ambiente
            </span>
          )}
        </div>
      </div>

      <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
        {editable ? (
          <div className="flex items-center gap-2">
            <FormSelect
              id={`ambiente-${assistant.id_usuario}`}
              value={currentId === null ? '' : String(currentId)}
              placeholder="Sin asignar"
              ariaLabel={`Ambiente de ${assistant.nombre_completo}`}
              disabled={disabled || saving || singleRoom !== null}
              className="w-full sm:w-60"
              options={classrooms.map((room) => ({ value: String(room.id_ambiente), label: room.nro_aula }))}
              onValueChange={(value) => onAssign(assistant, Number(value))}
            />

            {saving && (
              <Loader2
                role="status"
                aria-label="Guardando"
                className="size-4 shrink-0 animate-spin text-muted-foreground"
              />
            )}
          </div>
        ) : (
          currentRoom && (
            <span className="inline-flex items-center gap-1.5 text-sm font-medium">
              <DoorOpen className="size-4 text-muted-foreground" aria-hidden="true" />
              {currentRoom.nro_aula}
            </span>
          )
        )}

        {actions}
      </div>
    </li>
  )
}
