import { useEffect, useLayoutEffect, useMemo, useRef, useState, type UIEvent } from 'react'
import { LogIn, LogOut, PanelLeft } from 'lucide-react'
import { NavLink, useLocation, useNavigate } from 'react-router-dom'
import bertoSmall from '@/assets/logos/berto-pequeno-oscuro-animado.svg'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'
import { cn } from '@/lib/utils'
import { AREA_LABELS, LOGIN_PATH, LogoutConfirmDialog, useAuth, useCurrentUser } from '@/features/auth'
import { usePendingIncidentsCount } from '@/features/incidents'
import { usePendingInvitationsCount } from '@/features/invitations'
import { usePendingRectificationRequestsCount } from '@/features/risk-center/academic'
import type { NavBadge } from './navigation'
import { findActiveItem, visibleSections } from './navigationSelectors'
import { SidebarSection } from './SidebarSection'
import { useSidebarSections } from './useSidebarSections'

interface AppSidebarProps {
  /** Al navegar en móvil hay que cerrar el panel que contiene el menú. */
  onNavigate?: () => void
  /** Solo en escritorio: oculta el menú. Sin esta función (panel móvil) no se muestra el botón. */
  onCollapse?: () => void
  /** `id` del contenedor que `onCollapse` oculta, para `aria-controls`. */
  controlsId?: string
  /**
   * Solo en el panel móvil, que se desmonta al cerrarse: recibe el desplazamiento del `<nav>`
   * (como mucho una vez por fotograma) para que quien lo contiene lo recuerde.
   */
  onNavScroll?: (top: number) => void
  /**
   * Solo en el panel móvil: desplazamiento con el que debe nacer el `<nav>`. Su presencia (aunque
   * sea 0) activa la restauración y el ajuste de la entrada activa al montar.
   */
  initialNavScroll?: number
}

/** `true` si el elemento cabe entero dentro del área visible del contenedor. */
/** Si la entrada activa quedó fuera del área visible, la acerca lo justo (`nearest`) y sin animación. */
function revealActiveLink(nav: HTMLElement) {
  const activeLink = nav.querySelector<HTMLElement>('[aria-current="page"]')

  if (activeLink !== null && !isFullyVisible(nav, activeLink)) {
    activeLink.scrollIntoView({ block: 'nearest' })
  }
}

function isFullyVisible(container: HTMLElement, element: HTMLElement): boolean {
  const area = container.getBoundingClientRect()
  const box = element.getBoundingClientRect()

  return box.top >= area.top && box.bottom <= area.bottom
}

/**
 * Navegación lateral: en escritorio es fija, en móvil vive dentro de un panel.
 *
 * Las secciones salen de las capacidades del usuario, no de su rol (ver `visibleSections`), y se
 * pueden contraer; cuáles están abiertas se recuerda por usuario.
 *
 * El `<nav>` es el único elemento que se desplaza (la cabecera y la cuenta quedan fijas). Lleva la
 * barra fina del menú (`sciem-scroll-sidebar`, con los colores del sidebar) y un degradado de 16 px
 * arriba o abajo cuando queda contenido oculto en esa dirección, para que se note que hay más; en el
 * celular, donde la barra solo aparece al deslizar, el degradado es el aviso principal.
 *
 * En el panel móvil el menú se vuelve a montar en cada apertura. Para que reabrirlo lo deje donde
 * estaba, `onNavScroll` informa del desplazamiento e `initialNavScroll` lo restaura antes del
 * primer pintado (sin salto visible). Al montar (escritorio y celular) y cada vez que cambia la
 * entrada activa, si esta quedó fuera del área visible se acerca con `block: 'nearest'`; si ya se
 * ve, la posición se conserva exacta. Todo es instantáneo (nunca `behavior: 'smooth'`), así que
 * `prefers-reduced-motion` se respeta.
 *
 * Va sobre el teal profundo de la marca, así que sus colores salen de los tokens
 * del sidebar y no de los de superficie clara: el gris de texto secundario de la
 * aplicación resultaría ilegible aquí.
 */
export function AppSidebar({
  onNavigate,
  onCollapse,
  controlsId,
  onNavScroll,
  initialNavScroll
}: AppSidebarProps) {
  const navRef = useRef<HTMLElement>(null)
  const topSentinelRef = useRef<HTMLDivElement>(null)
  const bottomSentinelRef = useRef<HTMLDivElement>(null)
  const [hiddenAbove, setHiddenAbove] = useState(false)
  const [hiddenBelow, setHiddenBelow] = useState(false)
  const latestScroll = useRef(0)
  const pendingFrame = useRef<number | null>(null)
  const reportScroll = useRef(onNavScroll)

  useLayoutEffect(() => {
    reportScroll.current = onNavScroll
  })

  // Al montar (una vez): restaura el desplazamiento del panel móvil y acerca la entrada activa si quedó fuera.
  useLayoutEffect(() => {
    const nav = navRef.current
    if (nav === null) return

    if (initialNavScroll !== undefined) nav.scrollTop = initialNavScroll

    revealActiveLink(nav)
    // Solo al montar: después el usuario manda sobre el desplazamiento.
  }, [])

  // Contenido oculto arriba o abajo: un centinela en cada extremo del `<nav>`; si no se ve, hay más en esa
  // dirección. El observador sigue también los cambios de alto (abrir o cerrar una sección) sin escuchar el scroll.
  useEffect(() => {
    const nav = navRef.current
    const top = topSentinelRef.current
    const bottom = bottomSentinelRef.current
    if (nav === null || top === null || bottom === null || typeof IntersectionObserver === 'undefined') return

    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.target === top) setHiddenAbove(!entry.isIntersecting)
          if (entry.target === bottom) setHiddenBelow(!entry.isIntersecting)
        }
      },
      { root: nav }
    )
    observer.observe(top)
    observer.observe(bottom)

    return () => observer.disconnect()
  }, [])

  // Al desmontar, un fotograma pendiente no debe perder el último valor: se entrega al instante.
  useEffect(
    () => () => {
      if (pendingFrame.current === null) return

      cancelAnimationFrame(pendingFrame.current)
      pendingFrame.current = null
      reportScroll.current?.(latestScroll.current)
    },
    []
  )

  function handleNavScroll(event: UIEvent<HTMLElement>) {
    if (reportScroll.current === undefined) return

    latestScroll.current = event.currentTarget.scrollTop

    // Un aviso por fotograma como máximo: el desplazamiento dispara decenas de eventos por segundo.
    if (pendingFrame.current !== null) return

    pendingFrame.current = requestAnimationFrame(() => {
      pendingFrame.current = null
      reportScroll.current?.(latestScroll.current)
    })
  }

  const { user, area, capabilities } = useCurrentUser()
  const { estado, usuario, cerrarSesion } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const hasSession = estado === 'autenticado'

  const sections = useMemo(() => visibleSections(capabilities), [capabilities])
  const sectionIds = useMemo(() => sections.map((section) => section.id), [sections])
  const active = useMemo(() => findActiveItem(sections, pathname), [sections, pathname])
  const state = useSidebarSections(usuario?.id_usuario, sectionIds, active?.sectionId)
  const activeLinkShown = active ? state.isOpen(active.sectionId) : false

  // Al cambiar de ruta (el montaje ya lo cubre el efecto de arriba), la entrada activa queda a la vista.
  const mounted = useRef(false)
  useEffect(() => {
    if (!mounted.current) {
      mounted.current = true
      return
    }
    if (navRef.current !== null && activeLinkShown) revealActiveLink(navRef.current)
  }, [active?.itemId, activeLinkShown])

  // Solo se pide el contador si alguna entrada visible lo muestra.
  const showsPendingIncidents = sections.some((section) =>
    section.items.some((item) => item.badge === 'pendingIncidents')
  )
  const pendingIncidents = usePendingIncidentsCount(showsPendingIncidents)
  const showsPendingInvitations = sections.some((section) =>
    section.items.some((item) => item.badge === 'pendingInvitations')
  )
  const pendingInvitations = usePendingInvitationsCount(showsPendingInvitations)
  const showsPendingRectifications = sections.some((section) =>
    section.items.some((item) => item.badge === 'pendingRectifications')
  )
  const pendingRectifications = usePendingRectificationRequestsCount(showsPendingRectifications)
  const badges: Partial<Record<NavBadge, number>> = { pendingIncidents, pendingInvitations, pendingRectifications }

  const [confirmingLogout, setConfirmingLogout] = useState(false)

  function handleLoggedOut() {
    onNavigate?.()
    navigate(LOGIN_PATH, { replace: true })
  }

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      {/* Misma altura que la barra superior del contenido (`h-topbar`): una sola línea continua. */}
      <div className="flex h-topbar shrink-0 items-center gap-2 border-b border-sidebar-border px-3">
        <img src={bertoSmall} alt="" className="size-7.5 shrink-0" />
        <p className="sciem-wordmark min-w-0 flex-1 truncate" title="SCIEM — Control de Ingreso a Exámenes">
          SCIEM<span className="sr-only"> — Control de Ingreso a Exámenes</span>
        </p>

        {onCollapse && (
          <button
            type="button"
            onClick={onCollapse}
            aria-label="Ocultar menú"
            aria-expanded={true}
            aria-controls={controlsId}
            className="-mr-1 flex size-8 shrink-0 items-center justify-center rounded-md text-sb-sub outline-none hover:bg-sb-hover hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
          >
            <PanelLeft className="size-4" strokeWidth={1.75} aria-hidden="true" />
          </button>
        )}
      </div>

      <div className="relative flex min-h-0 flex-1 flex-col">
        <nav
          ref={navRef}
          onScroll={handleNavScroll}
          aria-label="Navegación principal"
          className="sciem-scroll-sidebar flex-1 overflow-y-auto overscroll-contain px-2 py-3"
        >
          <div ref={topSentinelRef} aria-hidden="true" className="h-px" />
          {sections.map((section) => (
            <SidebarSection
              key={section.id}
              section={section}
              open={state.isOpen(section.id)}
              onToggle={() => state.toggle(section.id)}
              activeItemId={active?.sectionId === section.id ? active.itemId : undefined}
              badges={badges}
              onNavigate={onNavigate}
            />
          ))}
          <div ref={bottomSentinelRef} aria-hidden="true" className="h-px" />
        </nav>

        {/* Aviso de «hay más»: no tapa la barra (6 px a la derecha) ni recibe clics. */}
        <div
          aria-hidden="true"
          data-testid="nav-fade-top"
          className={cn(
            'pointer-events-none absolute top-0 right-1.5 left-0 h-4 bg-linear-to-b from-sidebar to-transparent',
            'transition-opacity duration-150 motion-reduce:transition-none',
            hiddenAbove ? 'opacity-100' : 'opacity-0'
          )}
        />
        <div
          aria-hidden="true"
          data-testid="nav-fade-bottom"
          className={cn(
            'pointer-events-none absolute right-1.5 bottom-0 left-0 h-4 bg-linear-to-t from-sidebar to-transparent',
            'transition-opacity duration-150 motion-reduce:transition-none',
            hiddenBelow ? 'opacity-100' : 'opacity-0'
          )}
        />
      </div>

      <section aria-label="Cuenta" className="border-t border-sidebar-border px-4 py-3">
        <p className="sciem-overline pb-2 text-sb-group">Cuenta</p>

        <div className="flex items-center gap-2.5">
          <Avatar className="size-8">
            <AvatarFallback className="bg-sidebar-accent text-xs font-semibold text-sidebar-accent-foreground">
              {user.iniciales}
            </AvatarFallback>
          </Avatar>
          <div className="min-w-0">
            <p className="truncate text-sm font-medium text-sidebar-accent-foreground">{user.nombre}</p>
            <p className="truncate text-xs text-sb-sub">{user.rolEtiqueta ?? AREA_LABELS[area]}</p>
          </div>
        </div>

        {hasSession ? (
          <button
            type="button"
            onClick={() => setConfirmingLogout(true)}
            aria-haspopup="dialog"
            className="mt-3 flex h-11 w-full items-center gap-2 rounded-md px-2 text-sm font-medium text-sidebar-foreground outline-none hover:bg-sb-hover focus-visible:ring-2 focus-visible:ring-sidebar-ring md:h-9"
          >
            <LogOut className="size-4 shrink-0" aria-hidden="true" />
            Cerrar sesión
          </button>
        ) : (
          <NavLink
            to={LOGIN_PATH}
            onClick={onNavigate}
            className="mt-3 flex h-9 w-full items-center gap-2 rounded-md px-2 text-sm font-medium text-sidebar-foreground hover:bg-sb-hover"
          >
            <LogIn className="size-4 shrink-0" aria-hidden="true" />
            Iniciar sesión
          </NavLink>
        )}
      </section>

      <LogoutConfirmDialog
        open={confirmingLogout}
        onOpenChange={setConfirmingLogout}
        logout={cerrarSesion}
        onLoggedOut={handleLoggedOut}
      />
    </div>
  )
}
