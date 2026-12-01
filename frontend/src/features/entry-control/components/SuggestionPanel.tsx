import { useEffect, useRef, useState, type ReactNode } from 'react'

interface SuggestionPanelProps {
  children: ReactNode
}

/**
 * Panel flotante de sugerencias bajo un campo de búsqueda: se superpone al contenido en vez de empujarlo.
 *
 * El elemento padre debe ser `relative group/suggest` y contener el campo. El panel se ve mientras el foco esté en el
 * campo o en sus opciones; al salir se oculta. Esc lo cierra hasta que se vuelve a escribir. Presionar una opción no
 * le quita el foco al campo, así que el panel no se oculta antes de que llegue el clic (también al tocar en iPhone).
 */
export function SuggestionPanel({ children }: SuggestionPanelProps) {
  const ref = useRef<HTMLDivElement>(null)
  const [dismissed, setDismissed] = useState(false)

  useEffect(() => {
    const anchor = ref.current?.parentElement
    if (!anchor) return undefined

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setDismissed(true)
    }
    const onInput = () => setDismissed(false)

    anchor.addEventListener('keydown', onKeyDown)
    anchor.addEventListener('input', onInput)
    return () => {
      anchor.removeEventListener('keydown', onKeyDown)
      anchor.removeEventListener('input', onInput)
    }
  }, [])

  return (
    <div
      ref={ref}
      data-slot="suggestion-panel"
      hidden={dismissed}
      onMouseDown={(event) => event.preventDefault()}
      className="absolute inset-x-0 top-full z-30 mt-1 hidden overflow-hidden rounded-lg bg-popover text-popover-foreground shadow-md ring-1 ring-border group-focus-within/suggest:block"
    >
      {children}
    </div>
  )
}
