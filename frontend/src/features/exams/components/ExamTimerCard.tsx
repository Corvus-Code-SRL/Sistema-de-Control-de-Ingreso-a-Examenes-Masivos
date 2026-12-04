import { useState } from 'react'
import { useLocation } from 'react-router-dom'
import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp, Clock, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { examTimerEndsAt, formatExamTimer, useExamTimerRemaining } from '../hooks/useExamTimerRemaining'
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
 * Cronómetro visible fuera de «Control del examen» (HU-038): solo el nombre y el tiempo. Ocupa su propia franja
 * del marco para no tapar ningún botón; plegarlo u ocultarlo en cero es local y no cambia nada en el servidor.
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

  return (
    <div data-exam-timer className="shrink-0 px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] print:hidden sm:px-4">
      {collapsed ? (
        <div className="flex justify-center lg:justify-end">
          <Button type="button" variant="outline" size="sm" className="w-full max-w-72 lg:w-auto" onClick={toggle}
            aria-expanded={false} aria-label="Mostrar cronómetro">
            <ChevronUp className="lg:hidden" aria-hidden="true" />
            <ChevronLeft className="hidden lg:block" aria-hidden="true" />
            <Clock aria-hidden="true" />
          </Button>
        </div>
      ) : (
        <aside aria-label="Cronómetro del examen"
          className="mx-auto flex w-full max-w-sm items-center gap-2 rounded-xl border bg-card p-2 text-card-foreground shadow-sm lg:mr-0">
          <Button type="button" variant="ghost" size="icon-sm" className="order-last" onClick={toggle}
            aria-expanded aria-label="Ocultar cronómetro">
            <ChevronDown className="lg:hidden" aria-hidden="true" />
            <ChevronRight className="hidden lg:block" aria-hidden="true" />
          </Button>
          <p className="min-w-0 flex-1 truncate pl-1 text-sm font-semibold" title={exam.nombre_examen}>
            {exam.nombre_examen}
          </p>
          <p role="timer" aria-label={`Tiempo restante de ${exam.nombre_examen}`}
            className={cn('sciem-tnum text-xl font-semibold', finished && 'text-warn-fg')}>
            {formatExamTimer(seconds)}
          </p>
          <span role="status" className="sr-only">{finished ? 'Tiempo agotado' : ''}</span>
          {finished && (
            <Button type="button" variant="ghost" size="icon-sm" onClick={() => dismiss(exam)}
              aria-label="Quitar el cronómetro agotado">
              <X aria-hidden="true" />
            </Button>
          )}
        </aside>
      )}
    </div>
  )
}
