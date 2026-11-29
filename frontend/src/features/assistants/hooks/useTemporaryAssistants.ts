import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { temporaryAssistantService } from '../services/temporaryAssistantService'
import type { TemporaryAssistantsData } from '../types/temporaryAssistant.types'

export type TemporaryAssistantsStatus = 'loading' | 'ready' | 'error'

export interface UseTemporaryAssistants {
  data: TemporaryAssistantsData | null
  status: TemporaryAssistantsStatus
  error: ApiError | null
  /** Vuelve a pedir la lista sin vaciar la que ya se ve (tras crear, regenerar o desactivar). */
  refresh: () => Promise<void>
  /** Vuelve a cargar desde cero, para el botón «Reintentar» de una carga fallida. */
  retry: () => void
}

function toApiError(cause: unknown): ApiError {
  return cause instanceof ApiError ? cause : new ApiError(0, 'No se pudo cargar la información.')
}

/** Auxiliares temporales de un examen (HU-067). */
export function useTemporaryAssistants(examId: number): UseTemporaryAssistants {
  const [data, setData] = useState<TemporaryAssistantsData | null>(null)
  const [status, setStatus] = useState<TemporaryAssistantsStatus>('loading')
  const [error, setError] = useState<ApiError | null>(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()

    setStatus('loading')
    setError(null)

    temporaryAssistantService
      .list(examId, controller.signal)
      .then((result) => {
        if (controller.signal.aborted) return
        setData(result)
        setStatus('ready')
      })
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return
        setError(toApiError(cause))
        setStatus('error')
      })

    return () => controller.abort()
  }, [examId, attempt])

  const refresh = useCallback(async () => {
    try {
      setData(await temporaryAssistantService.list(examId))
      setError(null)
      setStatus('ready')
    } catch (cause: unknown) {
      setError(toApiError(cause))
      setStatus('error')
    }
  }, [examId])

  const retry = useCallback(() => setAttempt((value) => value + 1), [])

  return { data, status, error, refresh, retry }
}
