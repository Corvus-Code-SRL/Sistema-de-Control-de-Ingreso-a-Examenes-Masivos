import { useCallback, useEffect, useRef, type ComponentProps, type MouseEvent, type PointerEvent } from 'react'
import { ChevronDown, ChevronUp, Minus, Plus, type LucideIcon } from 'lucide-react'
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

type Direction = 1 | -1

/** Mantener presionado un botón del stepper: espera antes de repetir y luego repite el paso a este ritmo. */
const HOLD_DELAY_MS = 400
const HOLD_INTERVAL_MS = 80

// Los botones − y + son para el celular: desde `md` se ocultan solo con CSS y los reemplaza el stepper.
const STEP_ADDON_CLASSES = 'h-full self-stretch p-0 has-[>button]:mx-0 md:hidden'
// Ocupa el alto del grupo, que ya sigue la escala (48 px en el celular y 40 px en escritorio).
const STEP_CLASSES =
  'aspect-square h-full px-0 text-muted-foreground md:h-full aria-disabled:cursor-not-allowed aria-disabled:opacity-40 aria-disabled:hover:bg-transparent'

// Stepper de escritorio: una cápsula fina (20 × 28 px) dentro del campo, al final, con ▲ arriba y ▼ abajo.
// Sigue la forma del control nativo, pero con los tokens del sistema en los dos temas.
const STEPPER_CLASSES =
  'order-last mr-1.5 hidden h-7 w-5 shrink-0 flex-col overflow-hidden rounded-md border border-input bg-field md:flex'
const STEPPER_BUTTON_CLASSES =
  'flex min-h-0 flex-1 items-center justify-center text-muted-foreground outline-none transition-colors hover:bg-muted hover:text-foreground focus-visible:bg-muted focus-visible:text-foreground focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus disabled:cursor-not-allowed aria-disabled:cursor-not-allowed aria-disabled:opacity-40 aria-disabled:hover:bg-transparent aria-disabled:hover:text-muted-foreground'

/**
 * Repite una acción mientras se mantiene el puntero sobre un botón. `tick` devuelve `false` cuando ya no puede
 * avanzar (llegó al límite) y la repetición se detiene sola.
 */
function useHoldToRepeat(tick: (direction: Direction) => boolean) {
  const timer = useRef<number | undefined>(undefined)
  // Cada vuelta usa el `tick` más reciente: así lee el valor ya actualizado y no el de cuando empezó el gesto.
  const latestTick = useRef(tick)

  useEffect(() => {
    latestTick.current = tick
  })

  const stop = useCallback(() => {
    window.clearTimeout(timer.current)
    timer.current = undefined
  }, [])

  useEffect(() => stop, [stop])

  const start = useCallback(
    (direction: Direction) => {
      stop()

      const schedule = (delay: number) => {
        timer.current = window.setTimeout(() => {
          if (latestTick.current(direction)) schedule(HOLD_INTERVAL_MS)
          else stop()
        }, delay)
      }

      if (latestTick.current(direction)) schedule(HOLD_DELAY_MS)
    },
    [stop]
  )

  return { start, stop }
}

interface StepperButtonProps {
  direction: Direction
  label: string
  Icon: LucideIcon
  atLimit: boolean
  locked: boolean
  className?: string
  onPress: (direction: Direction) => void
  onRelease: () => void
  onActivate: (direction: Direction) => void
}

function StepperButton({
  direction,
  label,
  Icon,
  atLimit,
  locked,
  className,
  onPress,
  onRelease,
  onActivate,
}: StepperButtonProps) {
  return (
    <button
      type="button"
      data-step="desktop"
      className={cn(STEPPER_BUTTON_CLASSES, className)}
      aria-label={label}
      aria-disabled={atLimit || undefined}
      disabled={locked}
      // El ratón no le quita el foco al campo: las flechas del teclado siguen valiendo después de hacer clic.
      onMouseDown={(event: MouseEvent<HTMLButtonElement>) => {
        event.preventDefault()
        event.currentTarget.closest('[data-slot=input-group]')?.querySelector('input')?.focus()
      }}
      onPointerDown={(event: PointerEvent<HTMLButtonElement>) => {
        if (event.button > 0) return
        onPress(direction)
      }}
      onPointerUp={onRelease}
      onPointerLeave={onRelease}
      onPointerCancel={onRelease}
      onBlur={onRelease}
      // Con puntero el paso ya se dio al presionar; este clic (detail 0) es el de teclado o de un lector de pantalla.
      onClick={(event: MouseEvent<HTMLButtonElement>) => {
        if (event.detail === 0) onActivate(direction)
      }}
    >
      <Icon aria-hidden="true" className="size-3" strokeWidth={2.5} />
    </button>
  )
}

/**
 * Campo numérico del sistema (docs/design/componentes.md). En el celular lleva botones − y + a los lados del
 * número; desde `md` es un campo normal, con el número a la izquierda, el sufijo a la derecha y, al final, un
 * stepper vertical de dos botones (▲ ▼). También se ajusta con las flechas arriba y abajo del teclado. Los
 * controles nativos del navegador quedan siempre ocultos.
 *
 * Los botones nunca pasan de `min` ni de `max`; mantener presionado el del stepper repite el paso. Lo que se
 * escribe no se corrige: un valor fuera de rango marca el campo como inválido y lo resuelve la validación de
 * cada formulario. En el límite los botones usan `aria-disabled`: con `disabled`, `InputGroup` atenuaría el
 * campo entero.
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

  /**
   * Da un paso. Devuelve `true` si se puede seguir en esa dirección y `false` si ya no (límite o campo bloqueado).
   * Con el campo vacío, cualquiera de los dos botones empieza en el mínimo.
   */
  const stepBy = (direction: Direction): boolean => {
    if (locked || (direction < 0 ? atMin : atMax)) return false

    const next = clamp(current === null ? (min ?? 0) : current + direction * step)
    onValueChange(String(next))

    return direction < 0 ? next > (min ?? -Infinity) : next < (max ?? Infinity)
  }

  const hold = useHoldToRepeat(stepBy)

  return (
    <InputGroup className={cn(className)}>
      <InputGroupAddon align="inline-start" className={STEP_ADDON_CLASSES}>
        <InputGroupButton
          size="sm"
          className={STEP_CLASSES}
          data-step="mobile"
          aria-label={`Disminuir ${label}`}
          aria-disabled={atMin || undefined}
          disabled={locked}
          onClick={() => stepBy(-1)}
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
        className={cn(
          'sciem-tnum md:pl-3! md:text-left [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none',
          // En el celular, número y sufijo se leen juntos en el centro («30 lugares»): el número se apoya en la
          // mitad izquierda y el sufijo arranca en la derecha. Sin sufijo, el número va centrado.
          suffix ? 'pr-1! text-right' : 'text-center'
        )}
      />

      {suffix && (
        <InputGroupAddon
          align="inline-end"
          className="flex-1 justify-start pr-2 pl-0 md:flex-none md:justify-end md:pr-2"
        >
          <InputGroupText>{suffix}</InputGroupText>
        </InputGroupAddon>
      )}

      <InputGroupAddon align="inline-end" className={STEP_ADDON_CLASSES}>
        <InputGroupButton
          size="sm"
          className={STEP_CLASSES}
          data-step="mobile"
          aria-label={`Aumentar ${label}`}
          aria-disabled={atMax || undefined}
          disabled={locked}
          onClick={() => stepBy(1)}
        >
          <Plus aria-hidden="true" />
        </InputGroupButton>
      </InputGroupAddon>

      <div data-slot="number-stepper" className={STEPPER_CLASSES}>
        <StepperButton
          direction={1}
          label={`Aumentar ${label}`}
          Icon={ChevronUp}
          atLimit={atMax}
          locked={locked}
          onPress={hold.start}
          onRelease={hold.stop}
          onActivate={stepBy}
        />
        <StepperButton
          direction={-1}
          label={`Disminuir ${label}`}
          Icon={ChevronDown}
          atLimit={atMin}
          locked={locked}
          className="border-t border-input"
          onPress={hold.start}
          onRelease={hold.stop}
          onActivate={stepBy}
        />
      </div>
    </InputGroup>
  )
}
