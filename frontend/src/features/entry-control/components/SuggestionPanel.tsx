import { useEffect, useLayoutEffect, useState, type FocusEvent, type KeyboardEvent, type ReactNode } from 'react'
import { Popover, PopoverAnchor, PopoverContent } from '@/components/ui/popover'
import { blurActiveElement } from '../utils/focus'

/** Sugerencias que se ven a la vez; las demás se recorren con el desplazamiento del panel. */
export const VISIBLE_SUGGESTIONS = 4

/** Separación mínima entre el panel y el borde de la ventana, en píxeles. */
const VIEWPORT_MARGIN_PX = 8

/** Marca las opciones del panel que se recorren con las flechas. */
export const SUGGESTION_OPTION_SELECTOR = '[data-suggestion]'

interface SuggestionPanelProps {
  /** Campo de búsqueda al que se ancla el panel. */
  field: ReactNode
  /** Hay algo que mostrar: carga, error, aviso sin coincidencias o la lista. */
  open: boolean
  /** Nombre accesible del panel. */
  label: string
  children: ReactNode
}

/** Alto de las primeras `VISIBLE_SUGGESTIONS` filas; `null` si caben todas. Las filas pueden ocupar dos líneas. */
function visibleRowsHeight(content: HTMLElement): number | null {
  const rows = content.querySelectorAll<HTMLElement>('li')

  if (rows.length <= VISIBLE_SUGGESTIONS) return null

  const height = rows[VISIBLE_SUGGESTIONS].offsetTop - rows[0].offsetTop

  // Sin maquetación (panel aún sin dibujar) no hay medida que aplicar.
  return height > 0 ? height : null
}

/**
 * Panel flotante de sugerencias bajo un campo de búsqueda: se superpone al contenido en vez de empujarlo, tiene el
 * ancho del campo y nunca pasa del espacio disponible en la ventana.
 *
 * Se ve mientras el foco esté en el campo o en sus opciones. Esc lo cierra hasta que se vuelve a escribir. Las
 * flechas recorren las opciones y desde la primera se vuelve al campo. Presionar una opción no le quita el foco al
 * campo, así que el panel no se oculta antes de que llegue el clic (también al tocar en iPhone).
 */
export function SuggestionPanel({ field, open, label, children }: SuggestionPanelProps) {
  const [focused, setFocused] = useState(false)
  const [dismissed, setDismissed] = useState(false)
  const [root, setRoot] = useState<HTMLDivElement | null>(null)
  const [body, setBody] = useState<HTMLDivElement | null>(null)
  const [rowsHeight, setRowsHeight] = useState<number | null>(null)
  const visible = open && focused && !dismissed

  useLayoutEffect(() => {
    if (body !== null) setRowsHeight(visibleRowsHeight(body))
  })

  // El ancho lo fija la colocación del panel: al cambiar, un nombre puede pasar a dos líneas.
  useEffect(() => {
    if (body === null || typeof ResizeObserver === 'undefined') return undefined

    const observer = new ResizeObserver(() => setRowsHeight(visibleRowsHeight(body)))
    observer.observe(body)
    return () => observer.disconnect()
  }, [body])

  const focusField = () => root?.querySelector('input')?.focus()

  const handleBlur = (event: FocusEvent<HTMLDivElement>) => {
    if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false)
  }

  // En captura: el contenedor del popover haría que Tab girara entre las opciones en vez de seguir el formulario.
  const handleKeyDownCapture = (event: KeyboardEvent) => {
    if (event.key === 'Tab') {
      if ((event.target as HTMLElement).matches(SUGGESTION_OPTION_SELECTOR)) event.stopPropagation()
      return
    }
    if (!visible || (event.key !== 'ArrowDown' && event.key !== 'ArrowUp')) return

    const options = Array.from(root?.querySelectorAll<HTMLElement>(SUGGESTION_OPTION_SELECTOR) ?? [])
    const current = options.indexOf(event.target as HTMLElement)
    if (options.length === 0 || (current < 0 && event.key === 'ArrowUp')) return

    event.preventDefault()
    const next = event.key === 'ArrowDown' ? Math.min(current + 1, options.length - 1) : current - 1
    if (next < 0) focusField()
    else options[next].focus({ preventScroll: true })
  }

  return (
    <Popover open={visible}>
      <div
        ref={setRoot}
        onFocus={() => setFocused(true)}
        onBlur={handleBlur}
        onInput={() => setDismissed(false)}
        onKeyDownCapture={handleKeyDownCapture}
      >
        <PopoverAnchor asChild>
          <div>{field}</div>
        </PopoverAnchor>

        {/* Sin portal: las opciones quedan después del campo en el orden de tabulación. */}
        <PopoverContent
          portal={false}
          data-slot="suggestion-panel"
          role="group"
          aria-label={label}
          side="bottom"
          align="start"
          collisionPadding={VIEWPORT_MARGIN_PX}
          onOpenAutoFocus={(event) => event.preventDefault()}
          onCloseAutoFocus={(event) => event.preventDefault()}
          // Abrir y cerrar lo decide el foco del campo, no los toques fuera del panel.
          onInteractOutside={(event) => event.preventDefault()}
          onEscapeKeyDown={(event) => {
            event.preventDefault()
            focusField()
            setDismissed(true)
          }}
          onMouseDown={(event) => event.preventDefault()}
          onFocus={(event) => {
            const target = event.target as HTMLElement
            if (target.matches(SUGGESTION_OPTION_SELECTOR)) target.scrollIntoView({ block: 'nearest' })
          }}
          onClick={(event) => {
            if (!(event.target as HTMLElement).closest(SUGGESTION_OPTION_SELECTOR)) return
            // Con teclado la opción desaparece: el foco vuelve al campo y no se pierde. Con toque o ratón
            // (detail > 0) se le quita, para que el teclado del celular no tape «Verificar estudiante».
            if (event.detail === 0) focusField()
            else blurActiveElement()
          }}
          // Nunca más alto que el espacio libre de la ventana; dentro, el tope de filas visibles.
          className="max-h-(--radix-popover-content-available-height) w-(--radix-popover-trigger-width) gap-0 overflow-hidden p-0"
        >
          <div
            data-slot="suggestion-scroll"
            className="sciem-scroll-thin min-h-0 overflow-y-auto overscroll-contain"
            style={rowsHeight === null ? undefined : { maxHeight: rowsHeight }}
          >
            <div ref={setBody}>{children}</div>
          </div>
        </PopoverContent>
      </div>
    </Popover>
  )
}
