import { CircleCheck, Clock3, ShieldCheck } from 'lucide-react'

export type IdentityStatusKind = 'recibido' | 'completado' | 'vencido'

const CONTENT: Record<IdentityStatusKind, { title: string; description: string }> = {
  recibido: {
    title: 'Registro recibido',
    description: 'Ya puede cerrar esta página. En la puerta de su examen lleve su carnet de identidad.',
  },
  completado: {
    title: 'Registro ya completado',
    description: 'Este enlace ya se usó. No se muestran datos por seguridad.',
  },
  vencido: {
    title: 'El enlace ya venció',
    description: 'Pasaron más de 7 días desde que se envió. Si todavía necesita registrarse, pida a su docente un enlace nuevo.',
  },
}

/**
 * Pantallas finales de HU-069 (CA-3, CA-12, CA-13). Ninguna muestra datos del estudiante: ni nombre, ni
 * CI, ni foto.
 */
export function IdentityStatusScreen({ kind }: { kind: IdentityStatusKind }) {
  const { title, description } = CONTENT[kind]
  const Icon = kind === 'vencido' ? Clock3 : CircleCheck

  return (
    <section aria-live="polite" className="flex flex-col items-center gap-4 py-6 text-center">
      <span
        aria-hidden="true"
        className={
          kind === 'vencido'
            ? 'flex size-14 items-center justify-center rounded-full bg-warn-soft text-warn-fg'
            : 'flex size-14 items-center justify-center rounded-full bg-ok-soft text-ok-fg'
        }
      >
        <Icon className="size-7" />
      </span>
      <h1 className="text-xl font-semibold text-foreground">{title}</h1>
      <p className="text-sm text-muted-foreground">{description}</p>

      {kind === 'recibido' && (
        <div className="flex w-full items-start gap-3 rounded-lg border border-info-border bg-info-soft p-3 text-left text-info">
          <ShieldCheck aria-hidden="true" className="mt-0.5 size-4 flex-none" />
          <div className="text-xs">
            <p className="font-semibold">Su CI está protegido</p>
            <p>Nadie en SCIEM puede ver el número. En la puerta solo se comprueba si coincide.</p>
          </div>
        </div>
      )}
    </section>
  )
}
