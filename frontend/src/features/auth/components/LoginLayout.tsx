import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'
import { BertoGreeting } from './BertoGreeting'
import { BertoWavingPicture } from './BertoWavingPicture'
import { BertoWatcher } from './BertoWatcher'

/**
 * Marco de la pantalla de acceso (docs/design/rnf-02/17-login.html, L.1 y L.13).
 *
 * - Desde 768 px: panel de marca de ancho fijo a la izquierda sobre el color profundo, y la tarjeta
 *   del formulario centrada a la derecha. La tarjeta usa `max-width`, nunca un ancho fijo.
 * - Por debajo de 768 px el panel pasa a ser una barra superior y el formulario va en una tarjeta a todo
 *   el ancho, con Berto saludando en el espacio que queda debajo (solo si la pantalla es alta).
 *
 * Un solo juego de puntos de corte sirve al tamaño de ventana y al zoom: con el zoom al 200 % una
 * pantalla de 1440 px tiene un viewport efectivo de 720 px y cae, correctamente, en la versión móvil.
 */
export function LoginLayout({ children }: { children: ReactNode }) {
  return (
    <div className="flex min-h-dvh flex-col bg-background md:flex-row">
      <BrandPane />

      <main
        className={cn(
          'flex flex-1 flex-col px-4 pt-5 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
          'md:items-center md:justify-center md:p-10'
        )}
      >
        <div
          className={cn(
            'flex w-full flex-col gap-5 rounded-xl border border-border-soft bg-surface p-5 shadow-sm',
            'md:max-w-[400px] md:gap-6 md:p-9 xl:max-w-[440px]'
          )}
        >
          {children}
        </div>

        {/* Solo en el celular y con altura de sobra; en escritorio Berto está en el panel de marca. */}
        <div className="flex flex-1 items-center justify-center pt-6 md:hidden [@media(max-height:699px)]:hidden">
          <BertoWavingPicture />
        </div>
      </main>
    </div>
  )
}

function BrandPane() {
  return (
    <aside
      className={cn(
        'flex flex-none flex-col bg-sidebar px-5 pt-7 pb-6 text-sidebar-foreground',
        'md:min-h-dvh md:w-[360px] md:justify-between md:p-9 xl:w-[560px] xl:p-14'
      )}
    >
      <div className="flex items-center gap-3.5">
        <BertoWatcher className="size-15 flex-none" />
        <div>
          <p className="font-brand text-[22px] leading-[1.1] font-bold tracking-[.02em] text-on-solid">SCIEM</p>
          <p className="mt-[3px] text-[13px] leading-[1.3] text-sb-sub">Control de Ingreso a Exámenes</p>
        </div>
      </div>

      <div className="hidden flex-col gap-3.5 md:flex">
        <p className="font-brand text-[26px] leading-[34px] font-semibold tracking-[-.01em] text-on-solid xl:text-[32px] xl:leading-10">
          Control de ingreso a exámenes masivos
        </p>
        <p className="text-[15px] leading-6 text-sb-sub">Universidad Mayor de San Simón</p>
        {/*
          Berto de cuerpo entero. En pantallas bajas se oculta para no empujar el pie del panel; en el
          celular todo este bloque se oculta porque el panel es una barra superior (ahí saluda junto al
          formulario, ver LoginForm).
        */}
        {/* El margen deja sitio al globo, que sobresale por encima de la cabeza. */}
        <div className="mt-10 hidden self-start [@media(min-height:680px)]:block">
          <BertoGreeting />
        </div>
      </div>

      <p className="hidden text-xs text-sb-group md:block">Corvus Code S.R.L. · 2026</p>
    </aside>
  )
}
