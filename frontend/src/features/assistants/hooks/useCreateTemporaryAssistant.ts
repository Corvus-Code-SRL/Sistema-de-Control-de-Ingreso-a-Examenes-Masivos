import { useCallback, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import {
  EMPTY_DRAFT,
  toPayload,
  validateDraft,
  type TemporaryAssistantDraft,
} from '../lib/temporaryAssistantForm'
import { GENERIC_ACTION_ERROR } from '../lib/temporaryAssistantTexts'
import { temporaryAssistantService } from '../services/temporaryAssistantService'
import type {
  GeneratedCredentials,
  TemporaryAssistantErrors,
  TemporaryAssistantField,
} from '../types/temporaryAssistant.types'

const SERVER_FIELDS: readonly TemporaryAssistantField[] = ['nombre', 'apellidos', 'ci', 'telefono', 'id_ambiente']

interface Options {
  examId: number
  /** Con varios ambientes hay que elegir uno; con uno solo, el servidor lo asigna. */
  needsClassroom: boolean
  onCreated: (credentials: GeneratedCredentials) => void
}

export interface UseCreateTemporaryAssistant {
  draft: TemporaryAssistantDraft
  errors: TemporaryAssistantErrors
  /** Error que no es de un campo: un examen que ya terminó, un permiso negado o la red. */
  formError: string | null
  busy: boolean
  setField: (field: keyof TemporaryAssistantDraft, value: string) => void
  submit: () => Promise<void>
  reset: () => void
}

/** Formulario de creación de un auxiliar temporal: validación por campo y envío (HU-067). */
export function useCreateTemporaryAssistant({
  examId,
  needsClassroom,
  onCreated,
}: Options): UseCreateTemporaryAssistant {
  const [draft, setDraft] = useState<TemporaryAssistantDraft>(EMPTY_DRAFT)
  const [errors, setErrors] = useState<TemporaryAssistantErrors>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const setField = useCallback((field: keyof TemporaryAssistantDraft, value: string) => {
    setDraft((previous) => ({ ...previous, [field]: value }))
    setErrors((previous) => ({ ...previous, [field === 'ambiente' ? 'id_ambiente' : field]: undefined }))
  }, [])

  const reset = useCallback(() => {
    setDraft(EMPTY_DRAFT)
    setErrors({})
    setFormError(null)
  }, [])

  const submit = useCallback(async () => {
    if (busy) return

    const found = validateDraft(draft, needsClassroom)

    setErrors(found)
    setFormError(null)

    if (Object.keys(found).length > 0) return

    setBusy(true)

    try {
      const credentials = await temporaryAssistantService.create(examId, toPayload(draft))

      reset()
      onCreated(credentials)
    } catch (cause: unknown) {
      if (cause instanceof ApiError && cause.isValidation) {
        const fromServer: TemporaryAssistantErrors = {}

        for (const field of SERVER_FIELDS) {
          const message = cause.errors[field]?.[0]

          if (message) fromServer[field] = message
        }

        if (Object.keys(fromServer).length > 0) {
          setErrors(fromServer)
          return
        }
      }

      setFormError(cause instanceof ApiError ? cause.message : GENERIC_ACTION_ERROR)
    } finally {
      setBusy(false)
    }
  }, [busy, draft, examId, needsClassroom, onCreated, reset])

  return { draft, errors, formError, busy, setField, submit, reset }
}
