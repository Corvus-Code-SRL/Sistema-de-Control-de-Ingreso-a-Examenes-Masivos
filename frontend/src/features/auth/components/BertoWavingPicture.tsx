import bertoWavingDark from '@/assets/logos/berto-cuerpo-saludo-oscuro-animado.svg'
import bertoWavingLight from '@/assets/logos/berto-cuerpo-saludo-claro-animado.svg'
import { cn } from '@/lib/utils'

/**
 * Berto de cuerpo entero saludando sobre el fondo de la pantalla, que cambia con el tema del sistema:
 * en el oscuro su contorno se aclara para no perderse.
 */
export function BertoWavingPicture({ className }: { className?: string }) {
  return (
    <picture className={cn('flex', className)}>
      <source media="(prefers-color-scheme: dark)" srcSet={bertoWavingDark} />
      <img src={bertoWavingLight} alt="" className="h-36 w-auto" />
    </picture>
  )
}
