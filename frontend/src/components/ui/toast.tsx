import { useEffect } from 'react'
import { CircleAlert, CircleCheckBig, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { cn } from '@/lib/utils'

export interface ToastAction {
  label: string
  /** Ruta interna a la que lleva la acción. */
  to: string
}

export type ToastVariant = 'success' | 'error'

export interface ToastProps {
  title: string
  description: string
  duration?: number
  /** Acción siguiente que ofrece el aviso, como «Cargar nómina». */
  action?: ToastAction
  variant?: ToastVariant
  onClose: () => void
}

export function Toast({
  title,
  description,
  duration = 5000,
  action,
  variant = 'success',
  onClose,
}: ToastProps) {
  useEffect(() => {
    const timer = setTimeout(() => {
      onClose()
    }, duration)

    return () => clearTimeout(timer)
  }, [duration, onClose])

  const isError = variant === 'error'

  return (
    <div
      className={cn(
        'fixed top-20 inset-x-4 z-50 flex items-start gap-3 bg-card text-card-foreground p-3.5 rounded-lg border border-border shadow-lg animate-in fade-in slide-in-from-top-2 duration-200 sm:inset-x-auto sm:right-8 sm:w-[380px]',
        isError && 'border-l-4 border-l-danger'
      )}
      role="status"
      aria-live="polite"
    >
      {/* Icono de estado: éxito o error */}
      {isError ? (
        <CircleAlert className="mt-0.5 size-5 shrink-0 text-danger-fg" />
      ) : (
        <CircleCheckBig className="mt-0.5 size-5 shrink-0 text-ok" />
      )}

      {/* Contenido principal */}
      <div className="flex-1 min-w-0 pr-1">
        <div className="text-sm font-semibold text-foreground">{title}</div>
        <div className="text-xs text-muted-foreground mt-0.5 leading-normal">{description}</div>
        {action && (
          <Link
            to={action.to}
            onClick={onClose}
            className="mt-2 inline-flex text-xs font-medium text-brand-fg underline underline-offset-2 hover:text-brand-deep focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            {action.label}
          </Link>
        )}
      </div>

      {/* Botón de cierre */}
      <button
        type="button"
        onClick={onClose}
        className="text-subtle hover:text-foreground transition-colors p-0.5 rounded-sm"
        aria-label="Cerrar notificación"
      >
        <X className="size-4" />
      </button>
    </div>
  )
}
