import type { ComponentProps } from 'react'
import { Minus, Plus } from 'lucide-react'
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
  InputGroupText,
} from '@/components/ui/input-group'
import { cn } from '@/lib/utils'

type NumberInputProps = Omit<ComponentProps<'input'>, 'type' | 'value' | 'onChange' | 'min' | 'max' | 'step'> & {
  value: string | number
  /** Recibe el texto del campo; cada pantalla conserva su conversión (texto, número o `null`). */
  onValueChange: (value: string) => void
  /** Nombre del dato en minúsculas, para los botones: «Aumentar capacidad». */
  label: string
  min?: number
  max?: number
  step?: number
  /** Unidad que se muestra junto al valor: «min», «lugares». */
  suffix?: string
}

// Los botones son para el celular: desde `md` se ocultan solo con CSS y quedan las flechas del teclado.
const STEP_ADDON_CLASSES = 'h-full self-stretch p-0 has-[>button]:mx-0 md:hidden'
// Ocupa el alto del grupo, que ya sigue la escala (48 px en el celular y 40 px en escritorio).
const STEP_CLASSES =
  'aspect-square h-full px-0 text-muted-foreground md:h-full aria-disabled:cursor-not-allowed aria-disabled:opacity-40 aria-disabled:hover:bg-transparent'

/**
 * Campo numérico del sistema (docs/design/componentes.md). En el celular lleva botones − y + a los lados del
 * número; desde `md` es un campo normal, con el número a la izquierda y el sufijo a la derecha, y se ajusta con
 * las flechas arriba y abajo del teclado.
 *
 * Los botones nunca pasan de `min` ni de `max`. Lo que se escribe no se corrige: un valor fuera de rango
 * marca el campo como inválido y lo resuelve la validación de cada formulario. En el límite los botones usan
 * `aria-disabled`: con `disabled`, `InputGroup` atenuaría el campo entero.
 */
export function NumberInput({
  value,
  onValueChange,
  label,
  min,
  max,
  step = 1,
  suffix,
  disabled = false,
  readOnly = false,
  className,
  'aria-invalid': ariaInvalid,
  ...props
}: NumberInputProps) {
  const text = String(value)
  const parsed = Number(text)
  const current = text.trim() !== '' && Number.isFinite(parsed) ? parsed : null
  const outOfRange =
    current !== null && ((min !== undefined && current < min) || (max !== undefined && current > max))
  const invalid = outOfRange || ariaInvalid === true || ariaInvalid === 'true'

  const locked = disabled || readOnly
  const atMin = current !== null && min !== undefined && current <= min
  const atMax = current !== null && max !== undefined && current >= max

  const clamp = (next: number) => Math.min(Math.max(next, min ?? -Infinity), max ?? Infinity)
  // Con el campo vacío, cualquiera de los dos botones empieza en el mínimo.
  const move = (delta: number) => onValueChange(String(clamp(current === null ? (min ?? 0) : current + delta)))

  return (
    <InputGroup className={cn(className)}>
      <InputGroupAddon align="inline-start" className={STEP_ADDON_CLASSES}>
        <InputGroupButton
          size="sm"
          className={STEP_CLASSES}
          aria-label={`Disminuir ${label}`}
          aria-disabled={atMin || undefined}
          disabled={locked}
          onClick={() => {
            if (!atMin) move(-step)
          }}
        >
          <Minus aria-hidden="true" />
        </InputGroupButton>
      </InputGroupAddon>

      <InputGroupInput
        {...props}
        type="number"
        inputMode="numeric"
        min={min}
        max={max}
        step={step}
        value={value}
        disabled={disabled}
        readOnly={readOnly}
        aria-invalid={invalid || undefined}
        onChange={(event) => onValueChange(event.target.value)}
        className="sciem-tnum text-center md:pl-3! md:text-left [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
      />

      {suffix && (
        <InputGroupAddon align="inline-end" className="pr-2 md:pr-3">
          <InputGroupText>{suffix}</InputGroupText>
        </InputGroupAddon>
      )}

      <InputGroupAddon align="inline-end" className={STEP_ADDON_CLASSES}>
        <InputGroupButton
          size="sm"
          className={STEP_CLASSES}
          aria-label={`Aumentar ${label}`}
          aria-disabled={atMax || undefined}
          disabled={locked}
          onClick={() => {
            if (!atMax) move(step)
          }}
        >
          <Plus aria-hidden="true" />
        </InputGroupButton>
      </InputGroupAddon>
    </InputGroup>
  )
}
