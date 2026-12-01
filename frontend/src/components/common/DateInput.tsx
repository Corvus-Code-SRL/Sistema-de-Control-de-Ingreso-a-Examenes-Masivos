import type { ComponentProps } from 'react'
import { CalendarDays } from 'lucide-react'
import { cn } from '@/lib/utils'

type DateInputProps = Omit<ComponentProps<'input'>, 'type' | 'value'> & {
  /** Fecha `AAAA-MM-DD`, o cadena vacía si no hay. */
  value: string
  placeholder?: string
}

/** `AAAA-MM-DD` → `DD/MM/AAAA`, sin pasar por `Date` (evita el corrimiento de un día por zona horaria). */
function display(value: string): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
  return match ? `${match[3]}/${match[2]}/${match[1]}` : null
}

/**
 * Campo de fecha del sistema (docs/design/componentes.md): muestra la fecha como `DD/MM/AAAA` con el icono
 * de calendario, con las medidas y el foco de `Input`. Debajo hay un `<input type="date">` invisible que
 * cubre todo el campo: tocar en cualquier parte abre el calendario del navegador, el teclado sigue
 * funcionando y los formularios y las pruebas lo leen como un campo de fecha normal (mismo `id` y eventos).
 * `className` se aplica al contenedor (ancho del campo).
 */
export function DateInput({ value, placeholder = 'dd/mm/aaaa', className, disabled, onClick, ...props }: DateInputProps) {
  const shown = display(value)
  const invalid = props['aria-invalid'] === true || props['aria-invalid'] === 'true'

  return (
    <div
      data-slot="date-input"
      className={cn(
        'relative flex h-12 w-full min-w-0 items-center justify-between gap-2 rounded-lg border bg-field px-3 text-base transition-colors md:h-10 md:text-sm',
        'focus-within:border-ring focus-within:ring-3 focus-within:ring-focus',
        invalid ? 'border-destructive focus-within:ring-destructive/20' : 'border-input',
        disabled && 'cursor-not-allowed bg-dis-bg opacity-50',
        className
      )}
    >
      <span aria-hidden="true" className={cn('truncate', shown ? 'text-foreground' : 'text-muted-foreground')}>
        {shown ?? placeholder}
      </span>
      <CalendarDays aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
      <input
        {...props}
        type="date"
        value={value}
        disabled={disabled}
        onClick={(event) => {
          onClick?.(event)
          if (event.defaultPrevented) return
          try {
            event.currentTarget.showPicker?.()
          } catch {
            // Sin gesto del usuario o dentro de un iframe el navegador lo rechaza; el campo sigue editable.
          }
        }}
        className="absolute inset-0 size-full cursor-pointer opacity-0 disabled:cursor-not-allowed"
      />
    </div>
  )
}
