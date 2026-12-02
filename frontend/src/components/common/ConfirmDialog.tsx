import type { ComponentProps, ReactNode } from 'react'
import type { LucideIcon } from 'lucide-react'
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { cn } from '@/lib/utils'

type ButtonVariant = ComponentProps<typeof Button>['variant']

const ICON_TONES = {
  brand: 'bg-brand-soft text-brand-deep',
  danger: 'bg-danger-soft text-danger',
} as const

export interface ConfirmDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: ReactNode
  /** Puede llevar bloques (listas, varios párrafos): se dibuja en un `div`. */
  description?: ReactNode
  confirmLabel: string
  /** Texto del botón mientras la acción está en curso; por defecto, el mismo `confirmLabel`. */
  pendingLabel?: string
  cancelLabel?: string
  /** `danger` para acciones que sacan a la persona de lo que estaba haciendo (cerrar sesión, descartar). */
  tone?: 'default' | 'danger'
  /** Variante propia del botón de confirmar; por defecto la da `tone`. */
  confirmVariant?: ButtonVariant
  /** Icono del botón de confirmar (a la izquierda del texto). */
  confirmIcon?: LucideIcon
  /** Deshabilita solo el botón de confirmar (p. ej. no hay nada que enviar). */
  confirmDisabled?: boolean
  /** Icono en un círculo junto al título. */
  icon?: LucideIcon
  iconTone?: keyof typeof ICON_TONES
  /** Acción en curso: el diálogo no se cierra y los botones quedan deshabilitados (no hay doble clic). */
  pending?: boolean
  onConfirm: () => void
  /** Contenido extra entre la descripción y los botones: un resumen, el motivo escrito, un error. */
  children?: ReactNode
  /** Ancho propio desde `md` (por defecto `md:max-w-sm`), p. ej. `md:max-w-lg`. */
  contentClassName?: string
}

const ACTION_CLASSNAME = 'w-full text-base font-semibold md:w-auto md:text-sm'

/**
 * Confirmación de una acción con dos pasos, para que un toque accidental no la dispare.
 *
 * En el celular es una hoja anclada abajo, con botones grandes al alcance del pulgar; desde `md`, un diálogo
 * centrado. El foco inicial va a Cancelar (lo seguro) y Esc cierra sin confirmar. Mientras `pending`, nada lo
 * cierra: la acción ya salió y la persona tiene que ver cómo termina.
 */
export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  confirmLabel,
  pendingLabel,
  cancelLabel = 'Cancelar',
  tone = 'default',
  confirmVariant,
  confirmIcon: ConfirmIcon,
  confirmDisabled = false,
  icon: Icon,
  iconTone = 'brand',
  pending = false,
  onConfirm,
  children,
  contentClassName,
}: ConfirmDialogProps) {
  const variant: ButtonVariant = confirmVariant ?? (tone === 'danger' ? 'danger' : 'default')

  const heading = (
    <>
      <AlertDialogTitle className="text-lg leading-snug font-semibold">{title}</AlertDialogTitle>
      {description !== undefined && (
        <AlertDialogDescription asChild>
          <div className="text-pretty">{description}</div>
        </AlertDialogDescription>
      )}
    </>
  )

  return (
    <AlertDialog open={open} onOpenChange={(next) => !pending && onOpenChange(next)}>
      <AlertDialogContent
        mobileSheet
        className={contentClassName}
        onEscapeKeyDown={(event) => pending && event.preventDefault()}
      >
        <AlertDialogHeader className="place-items-start text-left">
          {Icon ? (
            <div className="flex items-start gap-3">
              <span
                aria-hidden="true"
                className={cn('flex size-10 shrink-0 items-center justify-center rounded-full', ICON_TONES[iconTone])}
              >
                <Icon className="size-5" />
              </span>
              <div className="min-w-0 space-y-1">{heading}</div>
            </div>
          ) : (
            heading
          )}
        </AlertDialogHeader>

        {/* Sin contenido (p. ej. un error que no ocurrió) no queda un hueco vacío en la rejilla. */}
        {children ? <div className="space-y-4 text-sm">{children}</div> : null}

        <AlertDialogFooter className="mb-0 gap-3 rounded-none border-0 bg-transparent px-4 pt-0 pb-0 md:-mb-4 md:rounded-b-xl md:border-t md:bg-muted/50 md:p-4">
          <AlertDialogCancel disabled={pending} className={ACTION_CLASSNAME}>
            {cancelLabel}
          </AlertDialogCancel>
          {/* Un botón propio y no AlertDialogAction: esa primitiva cierra el diálogo antes de que la acción termine. */}
          <Button
            type="button"
            variant={variant}
            disabled={pending || confirmDisabled}
            onClick={onConfirm}
            className={ACTION_CLASSNAME}
          >
            {pending ? <Spinner aria-hidden="true" role="presentation" /> : ConfirmIcon && <ConfirmIcon aria-hidden="true" />}
            {pending ? pendingLabel ?? confirmLabel : confirmLabel}
          </Button>
        </AlertDialogFooter>

        <p className="sr-only" aria-live="polite">
          {pending ? pendingLabel ?? confirmLabel : ''}
        </p>
      </AlertDialogContent>
    </AlertDialog>
  )
}
