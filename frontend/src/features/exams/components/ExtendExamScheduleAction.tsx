import { useId, useRef, useState, type FormEvent } from 'react'
import { Check, X } from 'lucide-react'
import { FormSelect } from '@/components/common/FormSelect'
import { Button } from '@/components/ui/button'
import {
  Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { ApiError } from '@/lib/api-client'
import { throttleWaitSeconds } from '@/lib/throttle'
import { examsService } from '../services/examsService'
import type { OfficialExamSchedule } from '../types/exams.types'
import { formatScheduleTime, previewExtendedEnd } from '../utils/officialExamSchedule'

interface ExtendExamScheduleActionProps {
  exam: OfficialExamSchedule
  onClose: () => void
  restoreFocus: (event: Event) => void
  onExtended: (exam: OfficialExamSchedule) => void
  onRefresh: () => void
}

export function ExtendExamScheduleAction({ exam, onClose, restoreFocus, onExtended, onRefresh }: ExtendExamScheduleActionProps) {
  const formId = useId()
  const [minutes, setMinutes] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)
  const inFlight = useRef(false)
  const options = exam.opciones_ampliacion ?? []
  const minuteOptions = options.map((option) => ({ value: String(option), label: `${option} minutos` }))
  const selected = options.find((option) => String(option) === minutes)
  const originalEnd = exam.fin_programado_en
  const preview = originalEnd && selected ? previewExtendedEnd(originalEnd, selected) : null

  async function extend(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (inFlight.current || selected === undefined || !originalEnd) return

    inFlight.current = true
    setPending(true)
    setError(null)
    try {
      const updated = await examsService.extendSchedule(exam.id_examen, selected)
      onExtended(updated)
    } catch (cause) {
      if (cause instanceof ApiError && (cause.status === 409 || cause.isForbidden)) onRefresh()
      if (cause instanceof ApiError && cause.isTooManyRequests) {
        const wait = Math.max(throttleWaitSeconds(cause), cause.retryAfter ?? 0)
        setError(`Muchas solicitudes seguidas. Intente nuevamente en ${wait} s.`)
      } else {
        setError(cause instanceof ApiError
          ? cause.errors.minutos_adicionales?.[0] ?? cause.message
          : 'No se pudo ampliar el horario. Intente nuevamente.')
      }
    } finally {
      inFlight.current = false
      setPending(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => { if (!open && !inFlight.current) onClose() }}>
      <DialogContent data-exam-schedule-dialog showCloseButton={false} onCloseAutoFocus={restoreFocus}
        className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md">
        <DialogClose asChild>
          <Button type="button" variant="ghost" size="icon-sm" className="absolute right-2 top-2"
            aria-label="Cerrar ampliación" disabled={pending}>
            <X aria-hidden="true" />
          </Button>
        </DialogClose>
        <DialogHeader className="pr-8">
          <DialogTitle>Ampliar tiempo</DialogTitle>
          <DialogDescription>
            El horario del examen solo puede ampliarse una vez. Los minutos se sumarán a la hora de finalización programada.
          </DialogDescription>
        </DialogHeader>
        <form className="space-y-4" onSubmit={(event) => void extend(event)}>
          <dl className="grid grid-cols-2 gap-3 rounded-lg bg-sunken p-3 text-sm">
            <div>
              <dt className="text-muted-foreground">Fin programado original</dt>
              <dd className="sciem-tnum font-medium">{formatScheduleTime(originalEnd, exam.inicio_programado)}</dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Nueva hora de finalización</dt>
              <dd className="sciem-tnum font-medium" aria-live="polite">
                {preview ? <time dateTime={preview}>{formatScheduleTime(preview, originalEnd)}</time> : '—'}
              </dd>
            </div>
          </dl>
          <div className="space-y-2">
            <Label htmlFor={`${formId}-minutes`}>Tiempo adicional</Label>
            <FormSelect id={`${formId}-minutes`} value={minutes} onValueChange={setMinutes}
              ariaLabel="Tiempo adicional" options={minuteOptions} placeholder="Seleccione los minutos" disabled={pending} />
          </div>
          {error && <p role="alert" className="text-sm text-danger-fg">{error}</p>}
          <DialogFooter>
            <DialogClose asChild>
              <Button type="button" variant="outline" disabled={pending}>Cancelar</Button>
            </DialogClose>
            <Button type="submit" variant="success" disabled={pending || selected === undefined}>
              <Check aria-hidden="true" /> {pending ? 'Ampliando…' : 'Confirmar ampliación'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
