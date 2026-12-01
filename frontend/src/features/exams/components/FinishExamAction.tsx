import { useRef, useState } from 'react'
import { CircleStop, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/components/ui/dialog'
import { ApiError } from '@/lib/api-client'
import { throttleWaitSeconds } from '@/lib/throttle'
import { useExamSchedules } from '../hooks/useExamSchedules'
import { examsService } from '../services/examsService'
import type { OfficialExamSchedule } from '../types/exams.types'
import { examSchedulePhase, formatScheduleTime } from '../utils/officialExamSchedule'

interface FinishExamActionProps {
  exam: OfficialExamSchedule
  onClose: () => void
  restoreFocus: (event: Event) => void
  onFinished: (exam: OfficialExamSchedule) => void
  onRefresh: () => void
}

export function FinishExamAction({ exam, onClose, restoreFocus, onFinished, onRefresh }: FinishExamActionProps) {
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const inFlight = useRef(false)
  const cancelButton = useRef<HTMLButtonElement>(null)
  const { now } = useExamSchedules()
  const phase = examSchedulePhase(exam, now)
  const endsEarly = phase === 'running' || phase === 'extended'

  async function finish() {
    if (inFlight.current) return
    inFlight.current = true
    setPending(true)
    setError(null)
    try {
      const finished = await examsService.finishExam(exam.id_examen)
      onFinished(finished)
    } catch (cause) {
      if (cause instanceof ApiError && (cause.status === 409 || cause.isForbidden)) {
        onRefresh()
        setError(cause.isForbidden ? 'No tiene autorización para finalizar este examen.' : cause.message)
      } else if (cause instanceof ApiError && cause.isTooManyRequests) {
        const wait = Math.max(throttleWaitSeconds(cause), cause.retryAfter ?? 0)
        setError(`Muchas solicitudes seguidas. Intente nuevamente en ${wait} s.`)
      } else {
        setError('No se pudo terminar el examen. Intente nuevamente.')
      }
    } finally {
      inFlight.current = false
      setPending(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => { if (!open && !inFlight.current) onClose() }}>
      <DialogContent
        data-exam-schedule-dialog
        showCloseButton={false}
        onCloseAutoFocus={restoreFocus}
        className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg"
        onOpenAutoFocus={(event) => {
          event.preventDefault()
          cancelButton.current?.focus()
        }}
      >
        <DialogClose asChild>
          <Button type="button" variant="ghost" size="icon-sm" className="absolute right-2 top-2"
            aria-label="Cerrar confirmación" disabled={pending}>
            <X aria-hidden="true" />
          </Button>
        </DialogClose>
        <DialogHeader className="gap-3 pr-8">
          <DialogTitle className="flex items-center gap-2">
            <CircleStop className="size-5 shrink-0 text-danger-fg" aria-hidden="true" /> ¿Terminar el examen?
          </DialogTitle>
          <DialogDescription>
            Al finalizar el examen, no podrá registrar nuevos ingresos, reportar nuevas incidencias ni utilizar el cronómetro.
            Esta acción es irreversible.
          </DialogDescription>
          {endsEarly && (
            <p role="status" className="rounded-lg border border-warn-border bg-warn-soft p-3 text-sm text-warn-fg">
              El examen aún no llega a su hora de finalización
              ({formatScheduleTime(exam.fin_efectivo_en, exam.inicio_programado)}). Si lo termina ahora,
              se cerrará antes de lo previsto.
            </p>
          )}
        </DialogHeader>
        {error && <p role="alert" className="text-sm text-danger-fg">{error}</p>}
        <DialogFooter>
          <DialogClose asChild>
            <Button ref={cancelButton} type="button" variant="outline" disabled={pending}>Cancelar</Button>
          </DialogClose>
          <Button type="button" variant="danger" disabled={pending} onClick={() => void finish()}>
            <CircleStop aria-hidden="true" /> {pending ? 'Terminando examen…' : 'Terminar examen'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
