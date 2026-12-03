import { cn } from '@/lib/utils'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

/** Valor interno de la opción que quita la selección: Radix Select no admite un valor vacío. */
const EMPTY_OPTION_VALUE = '__sin_seleccion__'

export interface FormSelectOption {
  value: string
  label: string
  disabled?: boolean
}

interface FormSelectProps {
  id: string
  value?: string
  placeholder: string
  options: FormSelectOption[]
  onValueChange: (value: string) => void
  disabled?: boolean
  invalid?: boolean
  /** Nombre accesible para lectores de pantalla y `getByRole('combobox', { name })`. */
  ariaLabel?: string
  className?: string
  /**
   * Alto máximo de la lista abierta. `compact` muestra unas 5 opciones (≈ 200 px) y el resto con la barra fina;
   * útil para listas largas y uniformes como horas y minutos. Por defecto, hasta el 60 % de la pantalla.
   */
  listSize?: 'default' | 'compact'
  /** Si se indica, la lista empieza con esta opción y elegirla entrega una cadena vacía (quita la selección). */
  emptyOptionLabel?: string
}

/** Selector controlado común para formularios; el contenido vive en un portal estable. */
export function FormSelect({
  id,
  value,
  placeholder,
  options,
  onValueChange,
  disabled = false,
  invalid = false,
  ariaLabel,
  className,
  listSize = 'default',
  emptyOptionLabel,
}: FormSelectProps) {
  return (
    <Select
      value={value ?? ''}
      onValueChange={(next) => onValueChange(next === EMPTY_OPTION_VALUE ? '' : next)}
      disabled={disabled}
    >
      <SelectTrigger
        id={id}
        aria-label={ariaLabel}
        aria-invalid={invalid || undefined}
        className={cn('w-full text-left', className)}
      >
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent
        position="popper"
        align="start"
        className={listSize === 'compact' ? 'max-h-[min(13rem,var(--radix-select-content-available-height))]' : undefined}
      >
        {emptyOptionLabel !== undefined && <SelectItem value={EMPTY_OPTION_VALUE}>{emptyOptionLabel}</SelectItem>}
        {options.map((option) => (
          <SelectItem key={option.value} value={option.value} disabled={option.disabled}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
}
