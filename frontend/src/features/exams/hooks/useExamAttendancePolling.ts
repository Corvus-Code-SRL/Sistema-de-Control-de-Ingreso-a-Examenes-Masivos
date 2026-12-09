import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useAuth, type SessionUser } from '@/features/auth'
import { env } from '@/config/env'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { throttleNotice } from '@/lib/throttle'

const MIN_INTERVAL_MS = 5_000
const POLL_INTERVAL_MS = Math.max(MIN_INTERVAL_MS, env.attendancePollIntervalMs)
const SEARCH_DELAY_MS = 300

type PollScope = 'catalog' | 'detail'
type PollFeedback = { actor: SessionUser | null; error?: ApiError; notice?: string }

// El detalle comparte su límite entre exámenes. El catálogo usa otro limitador en la API.
const retryDeadlines: Record<PollScope, WeakMap<SessionUser, number>> = {
  catalog: new WeakMap(),
  detail: new WeakMap(),
}

export function isAttendanceUnavailable(error: ApiError) {
  return [401, 403, 404, 409].includes(error.status)
}

function isFinished(data: unknown): boolean {
  // El resumen trae el estado en la raíz; el detalle, dentro de la respuesta de la nómina.
  const state = (data as { estado?: unknown; response?: { data?: { estado?: unknown } } } | null)
  return (state?.response?.data?.estado ?? state?.estado) === 'FINALIZADO'
}

/**
 * Actualiza el seguimiento de ingreso por actor y filtros, con pausas por límite de solicitudes
 * y detención al finalizar el examen o perder acceso.
 */
export function useExamAttendancePolling<T>(
  fetcher: (signal: AbortSignal) => Promise<T>,
  scope: PollScope,
  key = '',
  search?: string,
) {
  const { usuario: actor } = useAuth()
  const [snapshot, setSnapshot] = useState<{ actor: SessionUser | null; key: string; data: T } | null>(null)
  const [feedback, setFeedback] = useState<PollFeedback | null>(null)
  const [attempt, setAttempt] = useState(0)
  const lastSearch = useRef(search)
  const localDeadline = useRef(0)
  const stopped = useRef<{ actor: SessionUser | null } | null>(null)
  const reload = useCallback(() => setAttempt((value) => value + 1), [])

  // Una identidad nueva cada vez que cambia algo que exige empezar el ciclo de cero.
  const cycle = useMemo(() => ({ actor, attempt, key, scope, search }), [actor, attempt, key, scope, search])
  // Al cambiar la búsqueda se espera un momento para no consultar en cada tecla.
  const searchChanged = lastSearch.current !== search

  useEffect(() => {
    lastSearch.current = search
    setFeedback(null)
  }, [cycle, search])

  usePolling(async (signal): Promise<PollStep> => {
    // Sin acceso a este seguimiento no se insiste hasta que cambie la cuenta o se pida reintentar.
    if (stopped.current?.actor === actor) return { stop: true }

    const deadlines = retryDeadlines[scope]
    const deadline = actor ? (deadlines.get(actor) ?? 0) : localDeadline.current
    const remaining = deadline - performance.now()
    if (remaining > 0) {
      setFeedback({ actor, notice: throttleNotice(Math.ceil(remaining / 1000)) })
      return { delayMs: Math.ceil(remaining) }
    }

    try {
      const data = await fetcher(signal)
      if (signal.aborted) return undefined
      setSnapshot({ actor, key, data })
      setFeedback(null)
      // Un examen finalizado ya no cambia: se deja de consultar hasta un reintento o cambio de filtros.
      return isFinished(data) ? { stop: true } : undefined
    } catch (cause) {
      if (signal.aborted) return undefined

      const error = cause instanceof ApiError ? cause : new ApiError(0, 'No se pudo actualizar el seguimiento de ingreso.')
      if (error.isTooManyRequests) {
        const delay = Math.max(POLL_INTERVAL_MS, (error.retryAfter ?? 0) * 1000)
        const retryAt = performance.now() + delay
        if (actor) deadlines.set(actor, retryAt)
        else localDeadline.current = retryAt
        setFeedback({ actor, notice: throttleNotice(Math.ceil(delay / 1000)) })
        return { retryAfterMs: delay }
      }

      setFeedback({ actor, error })
      if (isAttendanceUnavailable(error)) {
        stopped.current = { actor }
        setSnapshot(null)
        return { stop: true }
      }
      return undefined
    }
  }, {
    intervalMs: POLL_INTERVAL_MS,
    immediate: !searchChanged,
    initialDelayMs: SEARCH_DELAY_MS,
    resetKey: cycle,
  })

  const current = snapshot?.actor === actor ? snapshot : null
  const currentFeedback = feedback?.actor === actor ? feedback : null

  return {
    data: current?.data ?? null,
    isUpdating: current !== null && current.key !== key,
    error: currentFeedback?.error ?? null,
    notice: currentFeedback?.notice ?? null,
    reload,
  }
}
