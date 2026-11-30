import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { throttleWaitSeconds } from '@/lib/throttle'
import { SITUATIONS_MAX_RETRY_MS, SITUATIONS_POLL_MS } from '../constants'
import { examSituationService } from '../services/examSituationService'
import type { SituationWorkspace, SituationWorkspaceFilters } from '../types/exam-situation.types'

export type WorkspaceFetcher = (
  examId: number, filters: SituationWorkspaceFilters, signal?: AbortSignal,
) => Promise<{ data: SituationWorkspace }>

const fetchSituationWorkspace: WorkspaceFetcher = (examId, filters, signal) =>
  examSituationService.context(examId, filters, signal)

/**
 * Un único ciclo por pantalla: no superpone peticiones y se detiene si el servidor rechaza el examen (409).
 * HU-042 reutiliza el ciclo con su propio endpoint de contexto.
 */
export function useExamSituationWorkspace(
  examId: number, roomId: number | undefined, search: string, page: number,
  fetchContext: WorkspaceFetcher = fetchSituationWorkspace,
) {
  const [data, setData] = useState<SituationWorkspace | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [revision, setRevision] = useState(0)
  const [attempt, setAttempt] = useState(0)
  const reload = useCallback(() => setAttempt((value) => value + 1), [])

  const failures = useRef(0)
  const cycle = useMemo(
    () => ({ examId, roomId, search, page, attempt, fetchContext }),
    [examId, roomId, search, page, attempt, fetchContext],
  )

  useEffect(() => {
    failures.current = 0
    setData(null)
    setError(null)
  }, [cycle])

  usePolling(async (signal): Promise<PollStep> => {
    try {
      const result = await fetchContext(examId, {
        id_ambiente: roomId, q: search || undefined, page,
      }, signal)
      if (signal.aborted) return undefined
      setData(result.data)
      setError(null)
      setRevision((value) => value + 1)
      failures.current = 0
      return undefined
    } catch (cause) {
      if (signal.aborted) return undefined
      const failure = cause instanceof ApiError ? cause : new ApiError(0, 'No se pudo actualizar la vista.')
      setError(failure.isServerError ? new ApiError(failure.status, 'No se pudo actualizar la vista.') : failure)
      if ([401, 403, 404, 409, 422].includes(failure.status)) {
        setData(null)
        return { stop: true }
      }
      if (failure.isTooManyRequests) {
        // Tras un 429 espera lo que pide el servidor (Retry-After) sin escalar el retroceso de red.
        failures.current = 0
        return { retryAfterMs: throttleWaitSeconds(failure) * 1000 }
      }
      failures.current += 1
      return { delayMs: Math.min(SITUATIONS_POLL_MS * 2 ** Math.min(failures.current, 3), SITUATIONS_MAX_RETRY_MS) }
    }
  }, { intervalMs: SITUATIONS_POLL_MS, resetKey: cycle })

  return { data, error, revision, reload }
}
