import { useEffect, useState } from 'react'
import { Check, Copy, TriangleAlert } from 'lucide-react'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { RESET_PASSWORD_RESULT_NOTICE, RESET_PASSWORD_RESULT_TITLE } from '../lib/passwordReset'
import type { ResetPasswordResult } from '../types/users.types'

interface TemporaryPasswordDialogProps {
  /** `null` mientras no haya contraseña que mostrar: al cerrarse, el padre la descarta. */
  result: ResetPasswordResult | null
  onClose: () => void
}

/**
 * Código y contraseña temporal de una cuenta recién restablecida.
 *
 * Es la única vez que se ve la contraseña: el servidor no la guarda en claro ni la vuelve a entregar. Por eso
 * solo se cierra con «Listo»: ni con Esc ni con un clic fuera.
 */
export function TemporaryPasswordDialog({ result, onClose }: TemporaryPasswordDialogProps) {
  return (
    <Dialog open={result !== null}>
      <DialogContent
        showCloseButton={false}
        onEscapeKeyDown={(event) => event.preventDefault()}
        onInteractOutside={(event) => event.preventDefault()}
      >
        {result && (
          <>
            <DialogHeader>
              <DialogTitle>{RESET_PASSWORD_RESULT_TITLE}</DialogTitle>
              <DialogDescription>{result.nombre_completo}</DialogDescription>
            </DialogHeader>

            <div className="space-y-3">
              <CopyableValue label="Código" value={result.cod_sis} />
              <CopyableValue label="Contraseña temporal" value={result.contrasenia} />
            </div>

            <Alert variant="warning">
              <TriangleAlert aria-hidden="true" />
              <AlertDescription>{RESET_PASSWORD_RESULT_NOTICE}</AlertDescription>
            </Alert>

            <DialogFooter>
              <Button type="button" onClick={onClose}>
                Listo
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}

interface CopyableValueProps {
  label: string
  value: string
}

function CopyableValue({ label, value }: CopyableValueProps) {
  const [state, setState] = useState<'idle' | 'copied' | 'failed'>('idle')

  useEffect(() => {
    if (state === 'idle') return

    const timer = setTimeout(() => setState('idle'), 2500)

    return () => clearTimeout(timer)
  }, [state])

  async function copy() {
    try {
      await navigator.clipboard.writeText(value)
      setState('copied')
    } catch {
      setState('failed')
    }
  }

  return (
    <div className="space-y-1">
      <div className="flex items-center justify-between gap-3 rounded-lg border border-border-soft bg-field p-3">
        <div className="min-w-0">
          <p className="text-xs font-medium text-muted-foreground">{label}</p>
          <p className="break-all font-mono text-base font-semibold text-foreground">{value}</p>
        </div>

        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => void copy()}
          aria-label={`Copiar ${label.toLowerCase()}`}
        >
          {state === 'copied' ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
          {state === 'copied' ? 'Copiado' : 'Copiar'}
        </Button>
      </div>

      {state === 'failed' && (
        <p role="alert" className="text-sm text-danger">
          No se pudo copiar. Seleccione el texto y cópielo a mano.
        </p>
      )}
    </div>
  )
}
