import { useEffect, useLayoutEffect, useRef, useState, type ChangeEvent, type ComponentProps } from 'react'
import { CalendarDays } from 'lucide-react'
import { Calendar } from '@/components/common/Calendar'
import { Button } from '@/components/ui/button'
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group'
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { displayToIso, isoToDisplay, maskDate, todayIso } from '@/lib/calendarDate'
import { cn } from '@/lib/utils'

type DatePickerProps = Omit<ComponentProps<'input'>, 'type' | 'value' | 'onChange' | 'min' | 'max'> & {
  /** Fecha `AAAA-MM-DD`, o cadena vacía. */
  value: string
  /** Recibe `AAAA-MM-DD`, o cadena vacía mientras la fecha está incompleta o no existe. */
  onChange: (value: string) => void
  min?: string
  max?: string
  /**
   * Cambiarlo vuelve a mostrar `value` y descarta lo escrito a medias. Hace falta al limpiar un formulario: con una
   * fecha incompleta el valor ya era vacío, así que `value` por sí solo no avisa del restablecimiento.
   */
  resetKey?: number
}

/** Posición del cursor que deja a su izquierda la misma cantidad de cifras. */
function caretAfter(text: string, digits: number): number {
  let seen = 0
  for (let index = 0; index < text.length; index += 1) {
    if (seen === digits) return index
    if (/\d/.test(text[index])) seen += 1
  }
  return text.length
}

/**
 * Campo de fecha del sistema (docs/design/componentes.md): se escribe como `DD/MM/AAAA` (las barras se ponen
 * solas) o se elige en el calendario propio, que abre el botón del icono o Alt + flecha abajo. El valor es
 * `AAAA-MM-DD`. Una fecha fuera de `min` y `max` escrita a mano se entrega igual, marcada como inválida, para
 * que la valide cada formulario. `className` se aplica al contenedor (ancho del campo).
 */
export function DatePicker({
  value,
  onChange,
  min,
  max,
  resetKey,
  placeholder = 'dd/mm/aaaa',
  className,
  disabled = false,
  readOnly = false,
  onFocus,
  onBlur,
  onKeyDown,
  'aria-invalid': ariaInvalid,
  ...props
}: DatePickerProps) {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState(() => isoToDisplay(value))
  const [editing, setEditing] = useState(false)
  const inputRef = useRef<HTMLInputElement | null>(null)
  const pendingCaret = useRef<number | null>(null)
  // El último valor que este campo conoce: distingue un cambio de afuera de lo que se está escribiendo.
  const knownValue = useRef(value)
  const knownResetKey = useRef(resetKey)

  useEffect(() => {
    if (value === knownValue.current && resetKey === knownResetKey.current) return
    knownValue.current = value
    knownResetKey.current = resetKey
    setText(isoToDisplay(value))
  }, [value, resetKey])

  // Al reescribir el texto con las barras, el cursor volvería al final si no se repone.
  useLayoutEffect(() => {
    if (pendingCaret.current === null) return
    inputRef.current?.setSelectionRange(pendingCaret.current, pendingCaret.current)
    pendingCaret.current = null
  }, [text])

  const emit = (next: string) => {
    if (next === knownValue.current) return
    knownValue.current = next
    onChange(next)
  }

  const handleType = (event: ChangeEvent<HTMLInputElement>) => {
    const input = event.currentTarget
    inputRef.current = input
    const raw = input.value
    const caret = input.selectionStart ?? raw.length
    const inputType = (event.nativeEvent as InputEvent).inputType ?? ''
    const next = maskDate(raw, inputType.startsWith('delete'))

    pendingCaret.current = caret < raw.length ? caretAfter(next, raw.slice(0, caret).replace(/\D/g, '').length) : null
    setText(next)
    emit(displayToIso(next) ?? '')
  }

  const choose = (next: string) => {
    setText(isoToDisplay(next))
    emit(next)
    setOpen(false)
  }

  const typed = displayToIso(text)
  const impossible = text.length === 10 && typed === null
  const incomplete = !editing && text !== '' && typed === null
  const outOfRange = typed !== null && ((!!min && typed < min) || (!!max && typed > max))
  const invalid = impossible || incomplete || outOfRange || ariaInvalid === true || ariaInvalid === 'true'

  const today = todayIso()
  const todayDisabled = (!!min && today < min) || (!!max && today > max)
  const locked = disabled || readOnly

  // `modal`, como los selects: con el calendario abierto la página no se desplaza y el panel no se va con ella.
  return (
    <Popover modal open={open} onOpenChange={setOpen}>
      {/* El panel toma como referencia el campo entero, no solo el botón. */}
      <PopoverAnchor asChild>
        <div className={cn('w-full min-w-0', className)}>
          <InputGroup>
            <InputGroupInput
              {...props}
              type="text"
              inputMode="numeric"
              autoComplete="off"
              placeholder={placeholder}
              value={text}
              disabled={disabled}
              readOnly={readOnly}
              aria-invalid={invalid || undefined}
              onChange={handleType}
              onFocus={(event) => {
                setEditing(true)
                onFocus?.(event)
              }}
              onBlur={(event) => {
                setEditing(false)
                onBlur?.(event)
              }}
              onKeyDown={(event) => {
                onKeyDown?.(event)
                if (event.altKey && event.key === 'ArrowDown' && !locked) {
                  event.preventDefault()
                  setOpen(true)
                }
              }}
              className="sciem-tnum"
            />
            <InputGroupAddon align="inline-end" className="h-full self-stretch p-0 has-[>button]:mr-0">
              <PopoverTrigger asChild>
                {/* `Button` y no `InputGroupButton`: el desplegable necesita el `ref` para devolver el foco. */}
                <Button
                  type="button"
                  variant="ghost"
                  disabled={locked}
                  aria-label="Abrir calendario"
                  className="aspect-square h-full px-0 text-muted-foreground md:h-full"
                >
                  <CalendarDays aria-hidden="true" />
                </Button>
              </PopoverTrigger>
            </InputGroupAddon>
          </InputGroup>
        </div>
      </PopoverAnchor>

      {/*
        Ancho: acompaña al campo. En escritorio entre 240 y 280 px (el del calendario del navegador); si el campo es
        más ancho, queda en 280 px pegado a su borde derecho. En el celular, el del campo, con un mínimo de 260 px
        porque los botones del encabezado son más grandes.
      */}
      <PopoverContent
        align="end"
        collisionPadding={8}
        aria-label="Elegir fecha"
        // El calendario pone el foco en el día; si no, iría al primer botón del encabezado.
        onOpenAutoFocus={(event) => event.preventDefault()}
        className="sciem-calendar w-(--radix-popover-trigger-width) max-w-(--radix-popover-content-available-width) min-w-65 rounded-xl md:min-w-60 md:max-w-70"
      >
        <Calendar value={typed ?? value} min={min} max={max} onSelect={choose} />
        <div className="sciem-calendar-footer flex items-center justify-between border-t border-border">
          <Button type="button" variant="ghost" size="sm" onClick={() => choose('')}>
            Borrar
          </Button>
          <Button type="button" variant="ghost" size="sm" disabled={todayDisabled} onClick={() => choose(today)}>
            Hoy
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}
