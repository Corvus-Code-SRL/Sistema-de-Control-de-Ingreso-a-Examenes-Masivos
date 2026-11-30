import { useCallback, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { GENERIC_ACTION_ERROR } from '../lib/temporaryAssistantTexts'
import { temporaryAssistantService } from '../services/temporaryAssistantService'
import type {
  GeneratedCredentials,
  TemporaryAssistant,
  TemporaryAssistantActionKind,
} from '../types/temporaryAssistant.types'

export interface PendingAction {
  kind: TemporaryAssistantActionKind
  assistant: TemporaryAssistant
}

interface Options {
  examId: number
  /** Se llama tras una acción que salió bien, para volver a pedir la lista. */
  onDone: (kind: TemporaryAssistantActionKind) => void | Promise<void>
  /** Se llama con la contraseña nueva; es la única vez que el docente la ve. */
  onRegenerated: (credentials: GeneratedCredentials) => void
}

export interface UseTemporaryAssistantAction {
  pending: PendingAction | null
  busy: boolean
  error: string | null
  ask: (kind: TemporaryAssistantActionKind, assistant: TemporaryAssistant) => void
  dismiss: () => void
  confirm: () => Promise<void>
}

/** Confirmación y ejecución de «Regenerar contraseña» y «Desactivar» sobre una cuenta temporal (HU-067). */
export function useTemporaryAssistantAction({
  examId,
  onDone,
  onRegenerated,
}: Options): UseTemporaryAssistantAction {
  const [pending, setPending] = useState<PendingAction | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const ask = useCallback((kind: TemporaryAssistantActionKind, assistant: TemporaryAssistant) => {
    setError(null)
    setPending({ kind, assistant })
  }, [])

  const dismiss = useCallback(() => {
    if (busy) return
    setPending(null)
    setError(null)
  }, [busy])

  const confirm = useCallback(async () => {
    if (pending === null || busy) return

    setBusy(true)
    setError(null)

    try {
      if (pending.kind === 'regenerate') {
        const credentials = await temporaryAssistantService.regeneratePassword(examId, pending.assistant.id_usuario)

        setPending(null)
        onRegenerated(credentials)
      } else {
        await temporaryAssistantService.deactivate(examId, pending.assistant.id_usuario)
        setPending(null)
      }

      await onDone(pending.kind)
    } catch (cause: unknown) {
      setError(cause instanceof ApiError ? cause.message : GENERIC_ACTION_ERROR)
    } finally {
      setBusy(false)
    }
  }, [busy, examId, onDone, onRegenerated, pending])

  return { pending, busy, error, ask, dismiss, confirm }
}
