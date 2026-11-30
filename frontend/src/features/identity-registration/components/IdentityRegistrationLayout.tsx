import type { ReactNode } from 'react'

/**
 * Marco de la página pública del registro de identidad (HU-069): barra con la marca y una sola tarjeta
 * centrada. Sin menú ni sidebar: el estudiante no tiene cuenta.
 */
export function IdentityRegistrationLayout({ children }: { children: ReactNode }) {
  return (
    <div className="flex min-h-dvh flex-col bg-background">
      <header className="flex items-center gap-3 bg-sidebar px-4 py-3 text-sidebar-foreground">
        <span
          aria-hidden="true"
          className="font-brand flex size-9 flex-none items-center justify-center rounded-lg bg-brand text-lg font-bold text-on-solid"
        >
          S
        </span>
        <div>
          <p className="font-brand text-base leading-tight font-bold text-on-solid">SCIEM</p>
          <p className="text-xs leading-tight text-sb-sub">Registro de identidad · UMSS</p>
        </div>
      </header>

      <main className="flex flex-1 justify-center px-4 py-6 md:py-10">
        <div className="flex w-full max-w-[480px] flex-col gap-5 md:rounded-xl md:border md:border-border-soft md:bg-surface md:p-8 md:shadow-sm">
          {children}
        </div>
      </main>
    </div>
  )
}
