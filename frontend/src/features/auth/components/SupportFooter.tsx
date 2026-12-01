import { supportEmail, supportMailto } from '../lib/support'
import { cn } from '@/lib/utils'

export const LINK_CLASSNAME =
  'rounded-sm font-semibold text-brand-fg outline-none hover:underline focus-visible:ring-3 focus-visible:ring-focus'

/**
 * «¿Problemas para ingresar?»: la salida real para quien no puede entrar por ningún camino. Sin correo de
 * soporte configurado remite al Administrador de su facultad en lugar de mostrar un enlace sin destino.
 */
export function SupportFooter({ sis, className }: { sis?: string; className?: string }) {
  const address = supportEmail()
  const href = supportMailto(sis)

  return (
    <p className={cn('text-center text-xs leading-[18px] text-muted-foreground', className)}>
      ¿Problemas para ingresar?
      <br />
      {address && href ? (
        <>
          Escriba a{' '}
          <a href={href} className={cn(LINK_CLASSNAME, 'break-all')}>
            {address}
          </a>
        </>
      ) : (
        'Contacte al Administrador de su facultad.'
      )}
    </p>
  )
}
