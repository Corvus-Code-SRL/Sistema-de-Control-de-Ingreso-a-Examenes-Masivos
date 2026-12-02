import { Link } from 'react-router-dom'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { cn } from '@/lib/utils'
import { DISABLED_REASON, type NavItem } from './navigation'
import { isConnected } from './navigationSelectors'

interface SidebarItemProps {
  item: NavItem
  active: boolean
  /** Valor del contador de la entrada, si tiene uno (ver `NavItem.badge`). */
  badgeCount?: number
  /** Al navegar en móvil hay que cerrar el panel que contiene el menú. */
  onNavigate?: () => void
}

const ROW_CLASSES =
  'flex min-h-9 w-full items-center rounded-md px-2.5 py-1.5 text-left text-sm leading-snug ' +
  'outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring'

/*
 * La fila centra su contenido (una línea queda al medio de los 36 px), y dentro el icono y el contador se
 * alinean con la PRIMERA línea: con una etiqueta de dos líneas no quedan flotando entre ambas. `mt-0.5`
 * centra 16 px de icono en la línea de 19 px (`leading-snug`).
 */
const CONTENT_CLASSES = 'flex w-full min-w-0 items-start gap-2.5'
const ICON_CLASSES = 'mt-0.5 size-4 shrink-0'

/**
 * Una entrada del menú: enlace si tiene destino y, si no, un botón deshabilitado que avisa que
 * aún no está disponible. El deshabilitado sigue siendo enfocable para que el teclado también
 * llegue al aviso, pero no navega.
 */
export function SidebarItem({ item, active, badgeCount, onNavigate }: SidebarItemProps) {
  if (!isConnected(item)) {
    return (
      <Tooltip>
        <TooltipTrigger asChild>
          <button
            type="button"
            aria-disabled="true"
            className={cn(ROW_CLASSES, 'cursor-not-allowed text-sb-group/70')}
          >
            <span className={CONTENT_CLASSES}>
              <item.icon className={ICON_CLASSES} aria-hidden="true" />
              <span className="min-w-0 flex-1 break-words">{item.label}</span>
            </span>
          </button>
        </TooltipTrigger>
        <TooltipContent side="right">{DISABLED_REASON}</TooltipContent>
      </Tooltip>
    )
  }

  return (
    <Link
      to={item.to}
      onClick={onNavigate}
      aria-current={active ? 'page' : undefined}
      className={cn(
        ROW_CLASSES,
        'transition-colors',
        active
          ? 'bg-brand font-semibold text-on-solid'
          : 'font-medium text-sidebar-foreground hover:bg-sb-hover'
      )}
    >
      <span className={CONTENT_CLASSES}>
        <item.icon className={ICON_CLASSES} aria-hidden="true" />
        <span className="min-w-0 flex-1 break-words">{item.label}</span>
        {badgeCount !== undefined && badgeCount > 0 && (
          <span className="mt-0.5 shrink-0 rounded-full bg-warn px-1.5 text-xs font-semibold text-on-accent">
            {badgeCount}
          </span>
        )}
      </span>
    </Link>
  )
}
