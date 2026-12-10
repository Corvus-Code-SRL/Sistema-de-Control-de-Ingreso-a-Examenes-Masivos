import { useCallback, useId, useRef, useState, type CSSProperties, type ReactNode, type Ref } from 'react'
import { Menu, PanelLeft } from 'lucide-react'
import { ConnectionStatus } from '@/components/common/ConnectionStatus'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'
import { Button, buttonVariants } from '@/components/ui/button'
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/components/ui/sheet'
import { useAuth, useCurrentUser } from '@/features/auth'
import { cn } from '@/lib/utils'
import { AppSidebar } from './AppSidebar'
import { SidebarResizeHandle } from './SidebarResizeHandle'
import { useSidebarLayout } from './useSidebarLayout'

interface AppFrameProps {
  /** `layout`: marco persistente de `AppLayout`. `standalone`: marco propio de una pantalla aislada. */
  mode: 'layout' | 'standalone'
  /** Contenido de la barra superior propio de la pantalla (migas, título móvil y período). */
  header: ReactNode
  mainRef?: Ref<HTMLElement>
  /**
   * Lo que flota sobre el contenido (el cronómetro). Se marca con `data-exam-timer="expanded|collapsed"` y el
   * contenido reserva ese alto al final para que todo pueda quedar por encima.
   */
  dock?: ReactNode
  children: ReactNode
}

/**
 * Marco de la aplicación: navegación lateral (fija y redimensionable en escritorio, desplegable en
 * móvil), barra superior y zona de contenido.
 *
 * En escritorio el menú se puede ocultar. Se oculta sin desmontarlo (ancho cero y `invisible`), de
 * modo que conserva su desplazamiento, sus secciones abiertas y sus consultas.
 *
 * El panel móvil sí se desmonta al cerrarse; por eso este marco guarda su desplazamiento y se lo
 * devuelve al abrirlo (ver `AppSidebar`).
 */
export function AppFrame({ mode, header, mainRef, dock, children }: AppFrameProps) {
  const { user } = useCurrentUser()
  const { usuario } = useAuth()
  const sidebarLayout = useSidebarLayout(usuario?.id_usuario)
  const { collapsed, width } = sidebarLayout
  const [menuOpen, setMenuOpen] = useState(false)
  const asideId = useId()
  const asideRef = useRef<HTMLElement>(null)
  // El panel móvil se desmonta al cerrarse: su desplazamiento se recuerda aquí, en memoria (una
  // recarga empieza arriba) y sin re-render, porque solo se lee al volver a montarlo.
  const mobileMenuScroll = useRef(0)
  const rememberMobileMenuScroll = useCallback((top: number) => {
    mobileMenuScroll.current = top
  }, [])

  return (
    <div data-shell={mode} className="flex min-h-screen bg-background">
      <aside
        ref={asideRef}
        id={asideId}
        data-collapsed={collapsed}
        style={{ '--sidebar-width': `${width}px` } as CSSProperties}
        className={cn(
          'relative hidden shrink-0 transition-[width] duration-200 ease-out lg:block print:hidden',
          'motion-reduce:transition-none data-[resizing=true]:transition-none',
          collapsed ? 'w-0' : 'w-[var(--sidebar-width)]'
        )}
      >
        <div className="sticky top-0 h-screen overflow-hidden">
          {/*
            Ancho fijo dentro de un contenedor que se encoge: el texto no se reacomoda mientras se
            anima. `invisible` llega al final de la transición y saca el menú del foco y del árbol
            de accesibilidad.
          */}
          <div
            className={cn(
              'h-full w-[var(--sidebar-width)] border-r border-sidebar-border',
              'transition-[visibility] duration-200 motion-reduce:transition-none',
              collapsed && 'invisible'
            )}
          >
            <AppSidebar onCollapse={sidebarLayout.toggle} controlsId={asideId} />
          </div>

          {!collapsed && (
            <SidebarResizeHandle
              width={width}
              targetRef={asideRef}
              onResize={sidebarLayout.setWidth}
              onReset={sidebarLayout.resetWidth}
            />
          )}
        </div>
      </aside>

      <div className="group/column flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-20 flex h-topbar shrink-0 items-center gap-2 border-b border-border bg-background px-4 print:hidden">
          <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
            {/*
              Sin `asChild`: las primitivas de shadcn no usan forwardRef y en React 18
              el ref de Radix no llegaría al botón. El estilo se toma de buttonVariants.
            */}
            <SheetTrigger
              className={cn(buttonVariants({ variant: 'ghost', size: 'icon-sm' }), '-ml-2 lg:hidden')}
              aria-label="Abrir menú"
            >
              <Menu className="size-4" strokeWidth={1.75} />
            </SheetTrigger>
            {/*
              El botón de cierre se centra en la cabecera del menú (40 px, `h-topbar`): en el celular mide lo mismo
              que ella (`icon-sm`, 40 px) y va arriba del todo; desde `md` mide 32 px y baja 4 px. Va sobre el
              fondo del sidebar, así que usa sus colores, como «Ocultar menú» en escritorio.
            */}
            <SheetContent
              side="left"
              className={cn(
                'w-72 p-0',
                '*:data-[slot=sheet-close]:top-0 *:data-[slot=sheet-close]:right-2 md:*:data-[slot=sheet-close]:top-1',
                '*:data-[slot=sheet-close]:text-sb-sub *:data-[slot=sheet-close]:hover:bg-sb-hover',
                '*:data-[slot=sheet-close]:hover:text-sidebar-foreground *:data-[slot=sheet-close]:focus-visible:ring-sidebar-ring'
              )}
            >
              <SheetTitle className="sr-only">Navegación principal</SheetTitle>
              <AppSidebar
                onNavigate={() => setMenuOpen(false)}
                onNavScroll={rememberMobileMenuScroll}
                initialNavScroll={mobileMenuScroll.current}
              />
            </SheetContent>
          </Sheet>

          {collapsed && (
            <Button
              type="button"
              variant="ghost"
              size="icon-sm"
              aria-label="Mostrar menú"
              aria-expanded={false}
              aria-controls={asideId}
              onClick={sidebarLayout.toggle}
              className="-ml-2 hidden text-muted-foreground hover:text-foreground lg:inline-flex"
            >
              <PanelLeft className="size-4" strokeWidth={1.75} aria-hidden="true" />
            </Button>
          )}

          {header}

          <Avatar className="ml-auto size-8 shrink-0 lg:hidden">
            <AvatarFallback className="text-xs">{user.iniciales}</AvatarFallback>
          </Avatar>
        </header>

        <ConnectionStatus />

        <main
          ref={mainRef}
          tabIndex={-1}
          className={cn(
            'flex-1 px-4 py-5 outline-none sm:px-6 sm:py-6',
            'group-has-[[data-exam-timer=expanded]]/column:pb-[calc(7rem+env(safe-area-inset-bottom))]',
            'sm:group-has-[[data-exam-timer=expanded]]/column:pb-[calc(7rem+env(safe-area-inset-bottom))]',
            'group-has-[[data-exam-timer=collapsed]]/column:pb-[calc(3.5rem+env(safe-area-inset-bottom))]',
            'sm:group-has-[[data-exam-timer=collapsed]]/column:pb-[calc(3.5rem+env(safe-area-inset-bottom))]'
          )}
        >
          {children}
        </main>
        {/* Con el teclado en pantalla el cronómetro se aparta del campo que se está escribiendo. */}
        {dock && (
          <div className="contents max-lg:group-has-[main_:is(input,textarea):focus]/column:hidden">{dock}</div>
        )}
      </div>
    </div>
  )
}
