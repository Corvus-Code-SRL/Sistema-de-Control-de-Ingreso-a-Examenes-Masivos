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
import {
  CLOSE_LABEL,
  COPIED_LABEL,
  COPY_FAILED_NOTICE,
  COPY_LABEL,
  CREDENTIALS_PASSWORD_NOTICE,
} from '../lib/temporaryAssistantTexts'
import type { GeneratedCredentials } from '../types/temporaryAssistant.types'

interface GeneratedCredentialsDialogProps {
  /** `null` mientras no haya credenciales que mostrar: al cerrarse, el padre las descarta. */
  credentials: GeneratedCredentials | null
  title: string
  onClose: () => void
}

/**
 * Código y contraseña de un auxiliar temporal recién creado o con la contraseña regenerada.
 *
 * Es la única vez que se ve la contraseña: el servidor no la guarda en claro ni la vuelve a entregar.
 */
export function GeneratedCredentialsDialog({ credentials, title, onClose }: GeneratedCredentialsDialogProps) {
  return (
    <Dialog open={credentials !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        {credentials && (
          <>
            <DialogHeader>
              <DialogTitle>{title}</DialogTitle>
              <DialogDescription>
                {credentials.nombre_completo} · CI {credentials.ci}
              </DialogDescription>
            </DialogHeader>

            <div className="space-y-3">
              <CredentialRow label="Código" value={credentials.cod_sis} />
              <CredentialRow label="Contraseña" value={credentials.contrasenia} />
            </div>

            <Alert variant="info">
              <TriangleAlert aria-hidden="true" />
              <AlertDescription>{CREDENTIALS_PASSWORD_NOTICE}</AlertDescription>
            </Alert>

            <DialogFooter>
              <Button type="button" onClick={onClose}>
                {CLOSE_LABEL}
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}

interface CredentialRowProps {
  label: string
  value: string
}

function CredentialRow({ label, value }: CredentialRowProps) {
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
          aria-label={`${COPY_LABEL} ${label.toLowerCase()}`}
        >
          {state === 'copied' ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
          {state === 'copied' ? COPIED_LABEL : COPY_LABEL}
        </Button>
      </div>

      {state === 'failed' && (
        <p role="alert" className="text-sm text-danger">
          {COPY_FAILED_NOTICE}
        </p>
      )}
    </div>
  )
}
