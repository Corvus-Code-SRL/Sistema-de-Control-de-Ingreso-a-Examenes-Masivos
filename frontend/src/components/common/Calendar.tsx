import { useEffect, useRef, useState, type KeyboardEvent } from 'react'
import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  addDays,
  addMonths,
  clampDate,
  FIRST_DATE,
  fullDateName,
  LAST_DATE,
  monthGrid,
  monthName,
  parseIso,
  shortMonthName,
  todayIso,
  toIso,
  weekdayFromMonday,
} from '@/lib/calendarDate'
import { cn } from '@/lib/utils'

const WEEKDAYS = [
  ['lu', 'lunes'],
  ['ma', 'martes'],
  ['mi', 'miércoles'],
  ['ju', 'jueves'],
  ['vi', 'viernes'],
  ['sá', 'sábado'],
  ['do', 'domingo'],
] as const

const CELL_CLASSES =
  'sciem-tnum flex items-center justify-center rounded-md border border-transparent text-sm outline-none transition-colors focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-focus aria-disabled:cursor-not-allowed aria-disabled:opacity-40'

interface CalendarProps {
  /** Día elegido, `AAAA-MM-DD` o cadena vacía. */
  value: string
  min?: string
  max?: string
  onSelect: (value: string) => void
}

/**
 * Calendario del sistema (docs/design/componentes.md): semana desde el lunes, en español. El título del mes
 * abre la elección de mes y año. Con teclado: flechas por día y por semana, Inicio y Fin de la semana,
 * RePág y AvPág por mes (con Mayús, por año).
 */
export function Calendar({ value, min: minProp, max: maxProp, onSelect }: CalendarProps) {
  // Sin límites del formulario (o vacíos) rigen los del calendario.
  const min = minProp && minProp > FIRST_DATE ? minProp : FIRST_DATE
  const max = maxProp && maxProp < LAST_DATE ? maxProp : LAST_DATE
  const today = todayIso()
  const selected = parseIso(value) ? value : ''
  // El día con foco decide también el mes que se ve.
  const [focused, setFocused] = useState(() => selected || clampDate(today, min, max))
  const [view, setView] = useState<'days' | 'months'>('days')
  const gridRef = useRef<HTMLDivElement>(null)
  // Al abrir y al moverse con el teclado, el foco sigue al día; al usar las flechas del encabezado, no.
  const followFocus = useRef(true)

  useEffect(() => {
    // Si se escribe otra fecha con el calendario abierto, se muestra su mes.
    if (selected) setFocused(selected)
  }, [selected])

  useEffect(() => {
    if (!followFocus.current || view !== 'days') return
    followFocus.current = false
    // `preventScroll`: el panel aún puede estar colocándose y la página no debe saltar.
    gridRef.current?.querySelector<HTMLElement>(`[data-date="${focused}"]`)?.focus({ preventScroll: true })
  }, [focused, view])

  const { year, month } = parseIso(focused)!
  const isDisabled = (iso: string) => iso < min || iso > max
  const monthOutside = (targetYear: number, targetMonth: number) =>
    toIso(targetYear, targetMonth + 1, 0) < min || toIso(targetYear, targetMonth, 1) > max

  // Una flecha se apaga solo si no queda ninguna fecha permitida en esa dirección. Desde una fecha escrita fuera
  // de rango, la otra sigue activa y lleva al rango.
  const step = view === 'days' ? 1 : 12
  const previousDisabled = (view === 'days' ? toIso(year, month, 0) : toIso(year - 1, 11, 31)) < min
  const nextDisabled = (view === 'days' ? toIso(year, month + 1, 1) : toIso(year + 1, 0, 1)) > max
  const goBy = (months: number) => setFocused(clampDate(addMonths(focused, months), min, max))

  const handleKeyDown = (event: KeyboardEvent) => {
    const targets: Record<string, () => string> = {
      ArrowLeft: () => addDays(focused, -1),
      ArrowRight: () => addDays(focused, 1),
      ArrowUp: () => addDays(focused, -7),
      ArrowDown: () => addDays(focused, 7),
      Home: () => addDays(focused, -weekdayFromMonday(focused)),
      End: () => addDays(focused, 6 - weekdayFromMonday(focused)),
      PageUp: () => addMonths(focused, event.shiftKey ? -12 : -1),
      PageDown: () => addMonths(focused, event.shiftKey ? 12 : 1),
    }
    const target = targets[event.key]
    if (!target) return

    event.preventDefault()
    const next = clampDate(target(), min, max)
    if (next === focused) return
    followFocus.current = true
    setFocused(next)
  }

  const days = monthGrid(year, month)
  const title = view === 'days' ? `${monthName(focused)} ${year}` : String(year)

  return (
    <div className="sciem-calendar-body flex flex-col">
      <div className="flex items-center justify-between gap-1">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="-ml-1 gap-1 px-2 font-semibold"
          aria-label={view === 'days' ? `${title}. Elegir mes y año` : `${title}. Volver a los días`}
          aria-expanded={view === 'months'}
          onClick={() => setView(view === 'days' ? 'months' : 'days')}
        >
          <span aria-live="polite">{title}</span>
          <ChevronDown
            aria-hidden="true"
            className={cn('transition-transform duration-200 motion-reduce:transition-none', view === 'months' && 'rotate-180')}
          />
        </Button>
        <div className="flex gap-1">
          <Button type="button" variant="ghost" size="icon-sm" disabled={previousDisabled}
            aria-label={view === 'days' ? 'Mes anterior' : 'Año anterior'} onClick={() => goBy(-step)}>
            <ChevronLeft aria-hidden="true" />
          </Button>
          <Button type="button" variant="ghost" size="icon-sm" disabled={nextDisabled}
            aria-label={view === 'days' ? 'Mes siguiente' : 'Año siguiente'} onClick={() => goBy(step)}>
            <ChevronRight aria-hidden="true" />
          </Button>
        </div>
      </div>

      {view === 'days' ? (
        <div ref={gridRef} role="grid" aria-label={title} onKeyDown={handleKeyDown} className="flex flex-col">
          <div role="row" className="grid grid-cols-7">
            {WEEKDAYS.map(([short, long]) => (
              <span key={short} role="columnheader" aria-label={long}
                className="sciem-calendar-weekday flex items-center justify-center text-xs font-medium text-muted-foreground">
                {short}
              </span>
            ))}
          </div>
          {Array.from({ length: 6 }, (_, week) => (
            <div key={week} role="row" className="grid grid-cols-7">
              {days.slice(week * 7, week * 7 + 7).map((day) => {
                const parts = parseIso(day)!
                const isSelected = day === selected
                const disabled = isDisabled(day)

                return (
                  <span key={day} role="gridcell" aria-selected={isSelected} className="flex p-px">
                    <button
                      type="button"
                      data-date={day}
                      tabIndex={day === focused ? 0 : -1}
                      aria-label={fullDateName(day)}
                      aria-current={day === today ? 'date' : undefined}
                      aria-pressed={isSelected}
                      aria-disabled={disabled || undefined}
                      onClick={() => {
                        if (!disabled) onSelect(day)
                      }}
                      className={cn(
                        CELL_CLASSES,
                        'sciem-calendar-day w-full',
                        parts.month !== month && 'text-muted-foreground opacity-60',
                        day === today && 'border-primary font-semibold',
                        isSelected
                          ? 'bg-primary font-semibold text-primary-foreground opacity-100'
                          : !disabled && 'hover:bg-muted'
                      )}
                    >
                      {parts.day}
                    </button>
                  </span>
                )
              })}
            </div>
          ))}
        </div>
      ) : (
        // Mismo alto que los días, para que el panel no salte al cambiar de vista.
        <div role="group" aria-label={`Meses de ${year}`}
          className="sciem-calendar-months grid grid-cols-3 grid-rows-4 gap-2">
          {Array.from({ length: 12 }, (_, index) => {
            const first = toIso(year, index, 1)
            const disabled = monthOutside(year, index)
            const isCurrent = index === month

            return (
              <button
                key={index}
                type="button"
                aria-label={`${monthName(first)} ${year}`}
                aria-pressed={isCurrent}
                aria-disabled={disabled || undefined}
                onClick={() => {
                  if (disabled) return
                  followFocus.current = true
                  setFocused(clampDate(addMonths(focused, index - month), min, max))
                  setView('days')
                }}
                className={cn(
                  CELL_CLASSES,
                  isCurrent ? 'bg-primary font-semibold text-primary-foreground' : !disabled && 'hover:bg-muted'
                )}
              >
                {shortMonthName(first)}
              </button>
            )
          })}
        </div>
      )}
    </div>
  )
}
