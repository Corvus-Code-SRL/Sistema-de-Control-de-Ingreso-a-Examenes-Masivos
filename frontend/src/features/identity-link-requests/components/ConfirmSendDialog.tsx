import { Mail } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Spinner } from '@/components/ui/spinner'
import type { RosterLinkTotals } from '../types/identityLinkRequest.types'

interface ConfirmSendDialogProps {
  open: boolean
  groupLabel: string
  validityDays: number
  totals: RosterLinkTotals
  sending: boolean
  onConfirm: () => void
  onCancel: () => void
}

/** CA-3: antes de enviar se ve qué pasa con cada grupo de estudiantes. Sin confirmar no se envía nada. */
export function ConfirmSendDialog({
  open,
  groupLabel,
  validityDays,
  totals,
  sending,
  onConfirm,
  onCancel,
}: ConfirmSendDialogProps) {
  const toSend = totals.a_enviar + totals.a_reintentar
  const rows: Array<[string, number]> = [
    ['Pendientes · se envían', totals.a_enviar],
    ['Con error o en revisión · se reenvían', totals.a_reintentar],
    ['Ya registrados · se omiten', totals.REGISTRADO],
    ['Con enlace vigente o en cola · se omiten', totals.ENLACE_VIGENTE + totals.EN_COLA],
  ]

  return (
    <Dialog open={open} onOpenChange={(next) => (!next && !sending ? onCancel() : undefined)}>
      <DialogContent showCloseButton={!sending}>
        <DialogHeader>
          <DialogTitle>{`¿Enviar ${toSend} ${toSend === 1 ? 'enlace' : 'enlaces'} de registro?`}</DialogTitle>
          <DialogDescription>
            {groupLabel}. Cada estudiante recibe un enlace personal, de un solo uso, válido {validityDays} días desde que se
            envía.
          </DialogDescription>
        </DialogHeader>

        <dl className="divide-y divide-border rounded-lg border border-border text-sm">
          {rows.map(([label, value]) => (
            <div key={label} className="flex items-center justify-between px-3 py-2">
              <dt className="text-muted-foreground">{label}</dt>
              <dd className="font-semibold text-foreground">{value}</dd>
            </div>
          ))}
        </dl>

        <div className="flex items-start gap-2 rounded-lg border border-info-border bg-info-soft p-3 text-xs text-info">
          <Mail aria-hidden="true" className="mt-0.5 size-4 flex-none" />
          <p>
            Los correos salen por lotes, unos pocos por minuto. El estado de cada estudiante se actualiza en esta vista; puede
            tardar algunos minutos.
          </p>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" disabled={sending} onClick={onCancel}>
            Cancelar
          </Button>
          <Button type="button" disabled={sending || toSend === 0} onClick={onConfirm}>
            {sending ? <Spinner data-icon="inline-start" /> : null}
            {`Enviar ${toSend} ${toSend === 1 ? 'enlace' : 'enlaces'}`}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
