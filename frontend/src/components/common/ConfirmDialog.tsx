import type { ComponentProps, ReactNode } from 'react'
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

type ButtonVariant = ComponentProps<typeof Button>['variant']

export interface ConfirmDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description: ReactNode
  confirmLabel: string
  /** Texto del botón mientras la acción está en curso; por defecto, el mismo `confirmLabel`. */
  pendingLabel?: string
  cancelLabel?: string
  /** `danger` para acciones que sacan a la persona de lo que estaba haciendo (cerrar sesión, descartar). */
  tone?: 'default' | 'danger'
  /** Acción en curso: el diálogo no se cierra y los botones quedan deshabilitados. */
  pending?: boolean
  onConfirm: () => void
}

const ACTION_CLASSNAME = 'h-12 w-full text-base font-semibold md:h-9 md:w-auto md:text-sm'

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
  pending = false,
  onConfirm,
}: ConfirmDialogProps) {
  const confirmVariant: ButtonVariant = tone === 'danger' ? 'danger' : 'default'

  return (
    <AlertDialog open={open} onOpenChange={(next) => !pending && onOpenChange(next)}>
      <AlertDialogContent mobileSheet onEscapeKeyDown={(event) => pending && event.preventDefault()}>
        <AlertDialogHeader className="place-items-start text-left">
          <AlertDialogTitle className="text-lg font-semibold">{title}</AlertDialogTitle>
          <AlertDialogDescription className="text-pretty">{description}</AlertDialogDescription>
        </AlertDialogHeader>

        <AlertDialogFooter className="mb-0 gap-3 rounded-none border-0 bg-transparent px-4 pt-0 pb-0 md:-mb-4 md:rounded-b-xl md:border-t md:bg-muted/50 md:p-4">
          <AlertDialogCancel disabled={pending} className={ACTION_CLASSNAME}>
            {cancelLabel}
          </AlertDialogCancel>
          {/* Un botón propio y no AlertDialogAction: esa primitiva cierra el diálogo antes de que la acción termine. */}
          <Button
            type="button"
            variant={confirmVariant}
            disabled={pending}
            onClick={onConfirm}
            className={ACTION_CLASSNAME}
          >
            {pending && <Spinner aria-hidden="true" role="presentation" />}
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
