import { useState } from 'react'
import { Volume2, VolumeX } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { useExamScheduleAudio } from '../hooks/useExamScheduleAudio'
import { supportsScreenWakeLock } from '../hooks/useScreenWakeLock'

/** Dice si la alarma del cronómetro podrá sonar en este dispositivo y permite comprobarlo antes del examen. */
export function ExamAlarmSoundStatus() {
  const { ready, test } = useExamScheduleAudio()
  const [failed, setFailed] = useState(false)
  const keepsScreenOn = supportsScreenWakeLock()
  const Icon = ready ? Volume2 : VolumeX

  async function testSound() {
    setFailed(false)
    setFailed(!(await test()))
  }

  return (
    <div className="grid gap-2 rounded-lg border p-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className={cn('flex items-center gap-2 font-medium', ready ? 'text-ok-fg' : 'text-warn-fg')}>
          <Icon aria-hidden="true" className="size-4 shrink-0" />
          {ready ? 'Sonido de alarma activo' : 'Sonido de alarma no garantizado'}
        </p>
        <Button type="button" variant="outline" size="sm" onClick={() => void testSound()}>Probar sonido</Button>
      </div>
      <p className="text-muted-foreground">
        Deje esta página abierta, suba el volumen y desactive el modo silencio.{' '}
        {keepsScreenOn
          ? 'La pantalla se mantendrá encendida mientras corra el cronómetro.'
          : 'Este navegador no puede mantener la pantalla encendida: evite que se bloquee.'}
      </p>
      <p aria-live="polite" className="text-warn-fg empty:hidden">
        {failed ? 'El navegador no permitió reproducir el sonido.' : ''}
      </p>
    </div>
  )
}
