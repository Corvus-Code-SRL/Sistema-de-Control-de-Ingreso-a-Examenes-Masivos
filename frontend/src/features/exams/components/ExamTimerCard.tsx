import { useState } from 'react'
import { useLocation } from 'react-router-dom'
import { ChevronDown, Clock, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { examTimerEndsAt, formatExamTimer, TIMER_WARNING_SECONDS, useExamTimerRemaining } from '../hooks/useExamTimerRemaining'
import { useExamTimers } from '../hooks/useExamTimers'
import type { ExamTimer } from '../services/examTimerService'
import {
  readCardCollapsed,
  readChosenExam,
  readDismissedTimers,
  saveCardCollapsed,
  saveDismissedTimers,
} from '../utils/timerPreferences'

const dismissKey = (timer: ExamTimer) => `${timer.id_examen}/${timer.cronometro_vence_en}`

/** El examen de la pantalla actual; si no, el último elegido en «Control del examen»; si no, el que vence antes. */
function pickTimer(timers: ExamTimer[], routeExam: string | null): ExamTimer | undefined {
  const find = (id: string | null) => timers.find(({ id_examen }) => String(id_examen) === id)
  return find(routeExam) ?? find(readChosenExam())
    ?? [...timers].sort((first, second) => examTimerEndsAt(first) - examTimerEndsAt(second))[0]
}

/**
 * Cronómetro visible fuera de «Control del examen» (HU-038): solo el nombre y el tiempo, en una tarjeta que flota
 * abajo (a la derecha, también en el celular) y por encima de las barras fijas al pie.
 * Plegarlo u ocultarlo en cero es local y no cambia nada en el servidor.
 */
export function ExamTimerCard() {
  const { timers, clock } = useExamTimers()
  const { pathname, search } = useLocation()
  const [collapsed, setCollapsed] = useState(readCardCollapsed)
  const [dismissed, setDismissed] = useState(readDismissedTimers)
  const routeExam = /^\/examenes\/(\d+)(?:\/|$)/.exec(pathname)?.[1] ?? new URLSearchParams(search).get('examen')
  const exam = pickTimer(timers.filter((timer) => !dismissed.includes(dismissKey(timer))), routeExam)
  const seconds = useExamTimerRemaining(exam, clock)

  if (!exam || seconds === null) return null

  function toggle() {
    saveCardCollapsed(!collapsed)
    setCollapsed(!collapsed)
  }

  function dismiss(timer: ExamTimer) {
    const next = [...dismissed, dismissKey(timer)]
    saveDismissedTimers(next)
    setDismissed(next)
  }

  const finished = seconds === 0
  const warning = seconds <= TIMER_WARNING_SECONDS

  return (
    <div data-exam-timer={collapsed ? 'collapsed' : 'expanded'}
      className={cn(
        'fixed z-30 right-[max(0.75rem,env(safe-area-inset-right))] lg:right-4',
        'bottom-[calc(var(--bottom-bar-offset,0px)+max(0.75rem,env(safe-area-inset-bottom)))] print:hidden'
      )}>
      {collapsed ? (
        <Button type="button" variant="outline" size="icon-float" onClick={toggle}
          className={cn('bg-card shadow-lg dark:bg-card', warning && 'text-warn-fg')}
          aria-label="Mostrar cronómetro" title="Mostrar cronómetro">
          <Clock aria-hidden="true" />
        </Button>
      ) : (
        <aside aria-label="Cronómetro del examen"
          className="w-52 rounded-xl border bg-card py-1.5 pr-1.5 pl-3 text-card-foreground shadow-lg">
          <div className="flex items-center gap-1">
            <p className="min-w-0 flex-1 truncate text-sm font-semibold" title={exam.nombre_examen}>
              {exam.nombre_examen}
            </p>
            <Button type="button" variant="ghost" size="icon-sm" className="hover:border-border" onClick={toggle}
              aria-label="Ocultar cronómetro" title="Ocultar cronómetro">
              <ChevronDown aria-hidden="true" />
            </Button>
          </div>
          <div className="flex min-h-10 items-center gap-1 md:min-h-8">
            <p role="timer" aria-label={`Tiempo restante de ${exam.nombre_examen}`}
              className={cn('sciem-tnum flex-1 text-3xl leading-none font-semibold', warning && 'text-warn-fg')}>
              {formatExamTimer(seconds)}
            </p>
            {finished && (
              <Button type="button" variant="ghost" size="icon-sm" onClick={() => dismiss(exam)}
                aria-label="Quitar el cronómetro agotado" title="Quitar el cronómetro agotado">
                <X aria-hidden="true" />
              </Button>
            )}
          </div>
          <span role="status" className="sr-only">{finished ? 'Tiempo agotado' : ''}</span>
        </aside>
      )}
    </div>
  )
}
