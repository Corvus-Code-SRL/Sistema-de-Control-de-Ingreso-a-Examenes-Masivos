import { useCallback, useEffect, useRef, useState } from 'react'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { throttleNotice } from '@/lib/throttle'
import { ENTRY_CONTROL_POLL_MS as NORMAL_POLL_MS } from '../constants'
import { entryControlService, isFullStatus, isPendingStatus } from '../services/entryControlService'
import type { EntryContext, EntryOpeningFailure, EntryStatus } from '../types/entry-control.types'

const FIRST_RETRY_MS = NORMAL_POLL_MS
const MAX_RETRY_MS = 30000

function message(error: unknown): string {
  if (error instanceof ApiError && error.status >= 500) {
    return 'El servidor no pudo responder. Intente nuevamente.'
  }
  return error instanceof Error ? error.message : 'No se pudo cargar el control de ingreso.'
}

/** Sin red, sin respuesta a tiempo o con un 5xx: lo que ya está en pantalla sigue valiendo. */
function isUnavailable(error: unknown): boolean {
  return error instanceof ApiError && error.isUnavailable
}

export function useEntryStatus(examId: number) {
  const [context, setContext] = useState<EntryContext | null>(null)
  const [status, setStatus] = useState<EntryStatus | null>(null)
  const [openingFailure, setOpeningFailure] = useState<EntryOpeningFailure | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [statusError, setStatusError] = useState<string | null>(null)
  const [lastUpdatedAt, setLastUpdatedAt] = useState<number | null>(() => {
    try {
      const stored = Number(window.sessionStorage.getItem(`entry-control:${examId}:updated-at`))
      return stored > 0 ? stored : null
    } catch {
      return null
    }
  })
  const [pollDelay, setPollDelay] = useState(NORMAL_POLL_MS)
  const [ended, setEnded] = useState(false)
  const version = useRef<string | undefined>(undefined)
  const inFlight = useRef(false)
  const networkFailures = useRef(0)
  const endedRef = useRef(false)
  const hasLoaded = useRef(false)
  // Hasta cuándo manda la espera de un 429: el sondeo la lee al terminar cada turno para no saltársela.
  const rateLimitedUntil = useRef(0)

  const pauseForRateLimit = useCallback((cause: unknown): boolean => {
    if (!(cause instanceof ApiError) || !cause.isTooManyRequests) return false
    const seconds = Math.max(NORMAL_POLL_MS / 1000, Math.ceil(cause.retryAfter ?? 0))
    rateLimitedUntil.current = Date.now() + seconds * 1000
    networkFailures.current = 0
    setPollDelay(seconds * 1000)
    setStatusError(throttleNotice(seconds))
    setLastUpdatedAt((previous) => previous ?? Date.now())
    return true
  }, [])

  /** Fallo de /contexto o de /estado: avisa que los datos quedaron viejos y fija la espera del reintento. */
  const registerFailure = useCallback((cause: unknown) => {
    if (pauseForRateLimit(cause)) return
    if (cause instanceof ApiError && cause.isNetworkFailure) {
      networkFailures.current += 1
      setPollDelay(Math.min(FIRST_RETRY_MS * 2 ** (networkFailures.current - 1), MAX_RETRY_MS))
    } else {
      networkFailures.current = 0
      setPollDelay(NORMAL_POLL_MS)
    }
    setStatusError(message(cause))
    setLastUpdatedAt((previous) => previous ?? Date.now())
  }, [pauseForRateLimit])

  const clearFailure = useCallback(() => {
    networkFailures.current = 0
    setPollDelay(NORMAL_POLL_MS)
    setStatusError(null)
  }, [])

  const refresh = useCallback(async (force = false) => {
    if (inFlight.current || endedRef.current) return
    inFlight.current = true
    try {
      const next = await entryControlService.status(examId, force ? undefined : version.current)
      if (isPendingStatus(next)) {
        version.current = undefined
        setStatus(null)
        setOpeningFailure(next.motivo_apertura)
      } else {
        version.current = next.version
        if (isFullStatus(next)) setStatus(next)
        setOpeningFailure(null)
      }
      clearFailure()
      const updatedAt = Date.now()
      setLastUpdatedAt(updatedAt)
      try {
        window.sessionStorage.setItem(`entry-control:${examId}:updated-at`, String(updatedAt))
      } catch {
        // El control sigue funcionando aunque el navegador impida guardar este dato.
      }
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 409) {
        endedRef.current = true
        setEnded(true)
        setStatusError(null)
        return
      }
      registerFailure(cause)
    } finally {
      inFlight.current = false
    }
  }, [examId, clearFailure, registerFailure])

  const load = useCallback(async () => {
    // Al actualizar un examen ya cargado la pantalla sigue a la vista; «Cargando» es solo de la primera carga.
    const reloading = hasLoaded.current
    if (!reloading) {
      setLoading(true)
      setError(null)
    }
    try {
      const nextContext = await entryControlService.context(examId)
      hasLoaded.current = true
      endedRef.current = false
      setEnded(false)
      setError(null)
      clearFailure()
      setContext(nextContext)
      if (!nextContext.ingreso_ordinario_cerrado && (nextContext.estado === 'PROGRAMADO' || nextContext.estado === 'EN_CURSO')) {
        await refresh(true)
      } else {
        version.current = undefined
        setStatus(null)
        setOpeningFailure(null)
      }
    } catch (cause) {
      if (reloading && isUnavailable(cause)) {
        registerFailure(cause)
        return
      }
      setStatusError(null)
      setError(message(cause))
      setLastUpdatedAt((previous) => previous ?? Date.now())
    } finally {
      setLoading(false)
    }
  }, [examId, refresh, clearFailure, registerFailure])

  useEffect(() => {
    version.current = undefined
    hasLoaded.current = false
    endedRef.current = false
    setEnded(false)
    setContext(null)
    setStatus(null)
    setOpeningFailure(null)
    void load()
  }, [load])

  // `pollDelay` ya incluye el retroceso de red y la espera de un 429: al cambiar, el ciclo se reprograma con él.
  usePolling(async (signal): Promise<PollStep> => {
    if (inFlight.current) return undefined
    try {
      const nextContext = await entryControlService.context(examId)
      if (signal.aborted) return undefined
      setContext(nextContext)
      if (nextContext.ingreso_ordinario_cerrado) clearFailure()
      else await refresh()
    } catch (cause) {
      if (signal.aborted) return undefined
      if (isUnavailable(cause)) registerFailure(cause)
      else pauseForRateLimit(cause)
    }
    // Un 429 (del contexto o del estado) es una espera del servidor que ningún disparo se salta.
    const retryAfterMs = rateLimitedUntil.current - Date.now()
    return retryAfterMs > 0 ? { retryAfterMs } : undefined
  }, {
    intervalMs: pollDelay,
    enabled: context !== null && !context.ingreso_ordinario_cerrado && !ended,
    immediate: false,
    initialDelayMs: pollDelay,
    resetKey: `${examId}:${context?.estado ?? ''}`,
  })

  return { context, status, openingFailure, loading, error, statusError, lastUpdatedAt, ended, refresh, reload: load }
}
