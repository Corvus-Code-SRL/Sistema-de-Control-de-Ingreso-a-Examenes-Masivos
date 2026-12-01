import { AlertCircle, RefreshCw } from 'lucide-react'
import type { ApiError } from '@/lib/api-client'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

interface ErrorStateProps {
  error: ApiError
  onRetry?: () => void
  className?: string
}

function errorTitle(error: ApiError): string {
  if (error.isForbidden) return 'Sin permiso'

  // Reintentar no sirve: hasta que el administrador configure el período, la respuesta será la misma.
  if (error.isNoCurrentPeriod) return 'Sin período académico vigente'

  return 'No se pudo cargar la información'
}

/**
 * Fallo de una consulta, con el mensaje que envió el servidor.
 *
 * El mensaje del backend ya está redactado para el docente (par inactivo,
 * grupo inexistente), así que se muestra tal cual en lugar de uno genérico. Un 403 se rotula
 * como falta de permiso: el rol de la sesión no puede ver el recurso, y la sesión sigue abierta.
 */
export function ErrorState({ error, onRetry, className }: ErrorStateProps) {
  return (
    <div
      role="alert"
      className={cn('flex flex-col items-center gap-3 px-6 py-12 text-center', className)}
    >
      <span
        aria-hidden="true"
        className="flex size-12 items-center justify-center rounded-full bg-danger-soft text-danger-fg"
      >
        <AlertCircle className="size-6" />
      </span>

      <div className="space-y-1">
        <p className="sciem-h3">{errorTitle(error)}</p>
        <p className="mx-auto max-w-md text-sm text-muted-foreground">{error.message}</p>
      </div>

      {onRetry && !error.isNoCurrentPeriod && (
        <Button variant="outline" size="sm" onClick={onRetry}>
          <RefreshCw className="size-4" />
          Reintentar
        </Button>
      )}
    </div>
  )
}
