import { ChevronDownIcon } from 'lucide-react'
import { cn } from 'cn'

/** Piezas comunes de los desplegables (selects, buscadores y selectores): movimiento y flecha. */

/** Aparición y cierre: fundido y un desplazamiento corto desde el campo, según el lado donde se abre. */
const DROPDOWN_MOTION =
  'duration-150 motion-reduce:animate-none data-open:animate-in data-open:fade-in-0 data-closed:animate-out data-closed:fade-out-0 data-[side=bottom]:slide-in-from-top-1 data-[side=top]:slide-in-from-bottom-1 data-[side=left]:slide-in-from-right-1 data-[side=right]:slide-in-from-left-1'

/**
 * Flecha de un desplegable: cerrado apunta hacia abajo y, al abrir, gira hacia arriba, se abra la lista hacia
 * donde se abra. El botón que la contiene lleva la clase `group/dropdown` y el `data-state` que pone Radix.
 */
function DropdownChevron({ className }: { className?: string }) {
  return (
    <ChevronDownIcon
      aria-hidden="true"
      data-slot="dropdown-chevron"
      className={cn(
        'pointer-events-none size-4 shrink-0 text-muted-foreground transition-transform duration-200 motion-reduce:transition-none group-data-[state=open]/dropdown:rotate-180',
        className
      )}
    />
  )
}

export { DROPDOWN_MOTION, DropdownChevron }
