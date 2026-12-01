import { cn } from '@/lib/utils'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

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
}: FormSelectProps) {
  return (
    <Select value={value ?? ''} onValueChange={onValueChange} disabled={disabled}>
      <SelectTrigger
        id={id}
        aria-label={ariaLabel}
        aria-invalid={invalid || undefined}
        className={cn('w-full text-left', className)}
      >
        <SelectValue placeholder={placeholder} />
      </SelectTrigger>
      <SelectContent position="popper" align="start">
        {options.map((option) => (
          <SelectItem key={option.value} value={option.value} disabled={option.disabled}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
}
