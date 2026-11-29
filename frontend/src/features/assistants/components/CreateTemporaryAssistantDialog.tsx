import { FormField } from '@/components/common/FormField'
import { FormSelect } from '@/components/common/FormSelect'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useCreateTemporaryAssistant } from '../hooks/useCreateTemporaryAssistant'
import {
  CANCEL_LABEL,
  CREATE_TEMPORARY_LABEL,
  MAX_FIRST_NAMES,
  MAX_LAST_NAMES,
} from '../lib/temporaryAssistantTexts'
import type { ExamClassroom } from '../types/assistant.types'
import type { GeneratedCredentials } from '../types/temporaryAssistant.types'

interface CreateTemporaryAssistantDialogProps {
  open: boolean
  examId: number
  classrooms: ExamClassroom[]
  onOpenChange: (open: boolean) => void
  onCreated: (credentials: GeneratedCredentials) => void
}

/**
 * Formulario de un auxiliar temporal: nombres, apellidos, CI, teléfono opcional y, solo si el examen tiene varios
 * ambientes, el ambiente donde controlará el ingreso. Con un solo ambiente el sistema lo asigna.
 */
export function CreateTemporaryAssistantDialog({
  open,
  examId,
  classrooms,
  onOpenChange,
  onCreated,
}: CreateTemporaryAssistantDialogProps) {
  const needsClassroom = classrooms.length > 1
  const form = useCreateTemporaryAssistant({
    examId,
    needsClassroom,
    onCreated: (credentials) => {
      onOpenChange(false)
      onCreated(credentials)
    },
  })
  const { draft, errors } = form

  function handleOpenChange(next: boolean) {
    if (form.busy) return
    if (!next) form.reset()
    onOpenChange(next)
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent>
        <form
          noValidate
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault()
            void form.submit()
          }}
        >
          <DialogHeader>
            <DialogTitle>{CREATE_TEMPORARY_LABEL}</DialogTitle>
            <DialogDescription>
              La cuenta sirve solo para este examen y vence a las 23:59 de su día. El sistema le entrega un código y
              una contraseña.
            </DialogDescription>
          </DialogHeader>

          <FormField id="tmp-nombre" label="Nombres" required error={errors.nombre}>
            <Input
              id="tmp-nombre"
              value={draft.nombre}
              maxLength={MAX_FIRST_NAMES}
              autoComplete="off"
              aria-invalid={errors.nombre ? true : undefined}
              aria-describedby={errors.nombre ? 'tmp-nombre-ayuda' : undefined}
              onChange={(event) => form.setField('nombre', event.target.value)}
            />
          </FormField>

          <FormField id="tmp-apellidos" label="Apellidos" required error={errors.apellidos}>
            <Input
              id="tmp-apellidos"
              value={draft.apellidos}
              maxLength={MAX_LAST_NAMES}
              autoComplete="off"
              aria-invalid={errors.apellidos ? true : undefined}
              aria-describedby={errors.apellidos ? 'tmp-apellidos-ayuda' : undefined}
              onChange={(event) => form.setField('apellidos', event.target.value)}
            />
          </FormField>

          <FormField id="tmp-ci" label="CI" required error={errors.ci}>
            <Input
              id="tmp-ci"
              value={draft.ci}
              inputMode="text"
              autoComplete="off"
              aria-invalid={errors.ci ? true : undefined}
              aria-describedby={errors.ci ? 'tmp-ci-ayuda' : undefined}
              onChange={(event) => form.setField('ci', event.target.value)}
            />
          </FormField>

          <FormField id="tmp-telefono" label="Teléfono (opcional)" error={errors.telefono}>
            <Input
              id="tmp-telefono"
              value={draft.telefono}
              inputMode="tel"
              autoComplete="off"
              aria-invalid={errors.telefono ? true : undefined}
              aria-describedby={errors.telefono ? 'tmp-telefono-ayuda' : undefined}
              onChange={(event) => form.setField('telefono', event.target.value)}
            />
          </FormField>

          {needsClassroom ? (
            <FormField id="tmp-ambiente" label="Ambiente" required error={errors.id_ambiente}>
              <FormSelect
                id="tmp-ambiente"
                value={draft.ambiente}
                placeholder="Elija un ambiente"
                ariaLabel="Ambiente"
                invalid={Boolean(errors.id_ambiente)}
                options={classrooms.map((room) => ({ value: String(room.id_ambiente), label: room.nro_aula }))}
                onValueChange={(value) => form.setField('ambiente', value)}
              />
            </FormField>
          ) : (
            classrooms.length === 1 && (
              <p className="text-sm text-muted-foreground">
                Ambiente: <span className="font-medium text-foreground">{classrooms[0].nro_aula}</span> (se asigna
                automáticamente).
              </p>
            )
          )}

          {form.formError && (
            <p role="alert" className="text-sm font-medium text-danger">
              {form.formError}
            </p>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" disabled={form.busy} onClick={() => handleOpenChange(false)}>
              {CANCEL_LABEL}
            </Button>
            <Button type="submit" disabled={form.busy}>
              {form.busy ? 'Creando...' : CREATE_TEMPORARY_LABEL}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
