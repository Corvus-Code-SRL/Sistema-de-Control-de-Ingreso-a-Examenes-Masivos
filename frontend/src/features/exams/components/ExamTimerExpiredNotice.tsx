import { AlarmClock, VolumeX } from 'lucide-react'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'

interface ExamTimerExpiredNoticeProps {
  examNames: string[]
  playing: boolean
  onSilence: () => void
  onAcknowledge: () => void
}

/** Aviso fijo de «Tiempo agotado»: queda en pantalla hasta que alguien lo confirma, haya sonado o no. */
export function ExamTimerExpiredNotice({ examNames, playing, onSilence, onAcknowledge }: ExamTimerExpiredNoticeProps) {
  return (
    <div className="fixed inset-x-3 top-[max(0.75rem,env(safe-area-inset-top))] z-50 mx-auto max-w-md print:hidden">
      <Alert variant="warning" className="shadow-lg">
        <AlarmClock aria-hidden="true" />
        <AlertTitle>Tiempo agotado</AlertTitle>
        <AlertDescription>
          <p className="break-words">{examNames.join(' · ')}</p>
          <div className="mt-2 flex flex-wrap justify-end gap-2">
            {playing && (
              <Button type="button" variant="outline" size="sm" onClick={onSilence}>
                <VolumeX aria-hidden="true" /> Silenciar
              </Button>
            )}
            <Button type="button" size="sm" onClick={onAcknowledge}>Entendido</Button>
          </div>
        </AlertDescription>
      </Alert>
    </div>
  )
}
