import { useCallback, useEffect, useRef, useState } from 'react'
import { usePolling, type PollStep } from '@/hooks/usePolling'
import { ApiError } from '@/lib/api-client'
import { throttleNotice, throttleWaitSeconds } from '@/lib/throttle'
import { LATE_ENTRY_POLL_MS } from '../constants'
import { LATE_ENTRY_MESSAGES } from '../components/lateEntryMessages'
import { lateEntryService } from '../services/lateEntryService'
import { useEntryRoomWarning } from './useEntryRoomWarning'
import {
  CONTROLLER_ROLE, LATE_ENTRY_REQUEST_STATUS, type ControllerRole, type LateEntryRequest, type LateEntryRequestStatus,
} from '../types/late-entry.types'

type Statuses = Map<number, LateEntryRequestStatus>

function statusesOf(requests: LateEntryRequest[]): Statuses {
  return new Map(requests.map((request) => [request.id_solicitud, request.estado]))
}

/** Lo que cambió desde la consulta anterior y merece un aviso para el rol. */
function transitionOf(previous: Statuses, requests: LateEntryRequest[], role: ControllerRole): string | null {
  if (role === CONTROLLER_ROLE.DOCENTE) {
    const fresh = requests.find((request) =>
      request.estado === LATE_ENTRY_REQUEST_STATUS.PENDIENTE && !previous.has(request.id_solicitud))

    return fresh ? LATE_ENTRY_MESSAGES.newRequest(fresh.estudiante.nombre_completo, fresh.ambiente.nro_aula) : null
  }

  const resolved = requests.find((request) =>
    previous.get(request.id_solicitud) === LATE_ENTRY_REQUEST_STATUS.PENDIENTE
    && request.estado !== LATE_ENTRY_REQUEST_STATUS.PENDIENTE)
  if (!resolved) return null

  return resolved.estado === LATE_ENTRY_REQUEST_STATUS.AUTORIZADA
    ? LATE_ENTRY_MESSAGES.waitingApproved
    : LATE_ENTRY_MESSAGES.waitingRejected
}

/**
 * Solicitudes de ingreso con retraso del examen: el docente ve todas y el auxiliar solo las suyas (lo
 * decide el servidor). Se cargan una vez por examen y, mientras `enabled` (examen EN_CURSO antes de su
 * fin programado), se consultan cada LATE_ENTRY_POLL_MS con la pestaña visible. Al cerrarse el examen
 * deja de consultar y conserva la última lista; si la vista se abre con el examen ya cerrado, muestra
 * la lista final.
 * `announcement` es el texto para la región aria-live cuando llega una solicitud o se resuelve una.
 * Ante un 429 (RNF-03) conserva la lista, avisa con `throttle` y se salta los ciclos dentro de la
 * espera que pide el servidor, igual que el seguimiento de ingreso.
 */
export function useLateEntryRequests(examId: number, role: ControllerRole, enabled: boolean) {
  const [requests, setRequests] = useState<LateEntryRequest[] | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [announcement, setAnnouncement] = useState<string | null>(null)
  const [busyId, setBusyId] = useState<number | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const roomWarning = useEntryRoomWarning()
  const [throttle, setThrottle] = useState<string | null>(null)
  const previous = useRef<Statuses | null>(null)
  const loadedExamId = useRef<number | null>(null)

  const apply = useCallback((next: LateEntryRequest[]) => {
    if (previous.current !== null) {
      const message = transitionOf(previous.current, next, role)
      if (message) setAnnouncement(message)
    }
    previous.current = statusesOf(next)
    setRequests(next)
  }, [role])

  async function load(signal: AbortSignal): Promise<PollStep> {
    try {
      const next = await lateEntryService.list(examId, signal)
      if (signal.aborted) return
      apply(next)
      loadedExamId.current = examId
      setError(null)
      setThrottle(null)
    } catch (cause) {
      if (signal.aborted) return
      if (cause instanceof ApiError && cause.isTooManyRequests) {
        // Conserva la lista y espera lo que pide el servidor antes del siguiente turno.
        const seconds = throttleWaitSeconds(cause)
        setThrottle(throttleNotice(seconds))
        return { retryAfterMs: Math.max(seconds * 1000, LATE_ENTRY_POLL_MS) }
      }
      setError(cause instanceof ApiError ? cause : new ApiError(0, LATE_ENTRY_MESSAGES.actionFailed))
    }
  }

  // Examen ya cerrado: una sola carga de la lista final, sin sondeo.
  useEffect(() => {
    if (enabled || loadedExamId.current === examId) return undefined
    const controller = new AbortController()
    void load(controller.signal)
    return () => controller.abort()
    // `load` cambia en cada render a propósito: la carga única depende solo del examen y de si se sondea.
  }, [examId, enabled])

  usePolling(load, { intervalMs: LATE_ENTRY_POLL_MS, enabled, resetKey: `${examId}:${role}` })

  async function resolve(
    requestId: number,
    approve: boolean,
    confirmOtherExam = false,
    confirmRoom = false,
    onDone?: () => void
  ): Promise<boolean> {
    setBusyId(requestId)
    setActionError(null)
    try {
      const updated = approve
        ? await (confirmRoom
          ? lateEntryService.approve(examId, requestId, confirmOtherExam, true)
          : lateEntryService.approve(examId, requestId, confirmOtherExam))
        : await lateEntryService.reject(examId, requestId)
      previous.current?.set(updated.id_solicitud, updated.estado)
      setRequests((current) => current?.map((item) => item.id_solicitud === updated.id_solicitud ? updated : item) ?? null)
      setAnnouncement(approve ? LATE_ENTRY_MESSAGES.approved : LATE_ENTRY_MESSAGES.rejected)
      onDone?.()
      return true
    } catch (cause) {
      if (roomWarning.capture(cause, () => void resolve(requestId, approve, confirmOtherExam, true, onDone))) return false
      if (cause instanceof ApiError && cause.isTooManyRequests) {
        setActionError(LATE_ENTRY_MESSAGES.throttled(throttleWaitSeconds(cause)))
        return false
      }
      setActionError(cause instanceof Error && cause.message !== '' ? cause.message : LATE_ENTRY_MESSAGES.actionFailed)
      return false
    } finally {
      setBusyId(null)
    }
  }

  /** Suma la solicitud recién enviada, así su resolución se anuncia aunque llegue antes de la siguiente consulta. */
  const track = useCallback((request: LateEntryRequest) => {
    previous.current = previous.current ?? new Map()
    previous.current.set(request.id_solicitud, request.estado)
    setRequests((current) => [
      request,
      ...(current ?? []).filter((item) => item.id_solicitud !== request.id_solicitud),
    ])
  }, [])

  return {
    requests,
    pending: (requests ?? []).filter((request) => request.estado === LATE_ENTRY_REQUEST_STATUS.PENDIENTE),
    error,
    throttle,
    announcement,
    busyId,
    actionError,
    /** `confirmOtherExam`: autoriza con la advertencia de otro examen a la vista. */
    approve: (requestId: number, confirmOtherExam = false, onDone?: () => void) =>
      resolve(requestId, true, confirmOtherExam, false, onDone),
    roomWarning,
    reject: (requestId: number) => resolve(requestId, false),
    track,
    clearAnnouncement: () => setAnnouncement(null),
  }
}
