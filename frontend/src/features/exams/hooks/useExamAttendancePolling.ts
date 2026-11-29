import { useCallback, useEffect, useRef, useState } from 'react'
import { useAuth, type SessionUser } from '@/features/auth'
import { ApiError } from '@/lib/api-client'
import { throttleNotice } from '@/lib/throttle'

const POLL_INTERVAL_MS = 5_000
const SEARCH_DELAY_MS = 300
const MAX_TIMEOUT_MS = 2 ** 31 - 1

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
  const previousSearch = useRef(search)
  const localDeadline = useRef(0)
  const stopped = useRef<{ actor: SessionUser | null } | null>(null)
  const reload = useCallback(() => setAttempt((value) => value + 1), [])

  useEffect(() => {
    if (stopped.current?.actor === actor) return

    const controller = new AbortController()
    const deadlines = retryDeadlines[scope]
    let timer: ReturnType<typeof setTimeout> | undefined
    const searchChanged = previousSearch.current !== search
    previousSearch.current = search
    setFeedback(null)

    function schedule(delay: number) {
      timer = setTimeout(() => { void refresh() }, Math.min(delay, MAX_TIMEOUT_MS))
    }

    async function refresh() {
      const deadline = actor ? (deadlines.get(actor) ?? 0) : localDeadline.current
      const remaining = deadline - performance.now()
      if (remaining > 0) {
        setFeedback({ actor, notice: throttleNotice(Math.ceil(remaining / 1000)) })
        schedule(Math.ceil(remaining))
        return
      }

      try {
        const data = await fetcher(controller.signal)
        if (controller.signal.aborted) return
        setSnapshot({ actor, key, data })
        setFeedback(null)
        schedule(POLL_INTERVAL_MS)
      } catch (cause) {
        if (controller.signal.aborted) return

        const error = cause instanceof ApiError ? cause : new ApiError(0, 'No se pudo actualizar el seguimiento de ingreso.')
        if (error.isTooManyRequests) {
          const delay = Math.max(POLL_INTERVAL_MS, (error.retryAfter ?? 0) * 1000)
          const retryAt = performance.now() + delay
          if (actor) deadlines.set(actor, retryAt)
          else localDeadline.current = retryAt
          setFeedback({ actor, notice: throttleNotice(Math.ceil(delay / 1000)) })
          schedule(delay)
          return
        }

        setFeedback({ actor, error })
        if (isAttendanceUnavailable(error)) {
          stopped.current = { actor }
          setSnapshot(null)
          return
        }
        schedule(POLL_INTERVAL_MS)
      }
    }

    if (searchChanged) schedule(SEARCH_DELAY_MS)
    else void refresh()

    return () => {
      clearTimeout(timer)
      controller.abort()
    }
    // La clave identifica el examen y los parámetros usados por el fetcher.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [actor, attempt, key, scope, search])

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
