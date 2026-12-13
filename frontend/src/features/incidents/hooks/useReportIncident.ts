import { useEffect, useRef, useState } from 'react'
import { MAX_REPORT_FILES } from '@/config/uploads'
import { ApiError } from '@/lib/api-client'
import { ATTEMPT_REPORT_ERRORS } from '../components/reportIncidentMessages'
import { incidentService } from '../services/incidentService'
import { EVIDENCE_MESSAGES, evidenceError } from '../utils/evidenceFiles'
import {
  FAULT_CONTEXT, REPORT_INCIDENT_FLOW,
  type IncidentFormErrors, type IncidentReportInput, type IncidentType, type IncidentDialogContext,
} from '../types/incident.types'

/** El servidor nombra el campo `evidencia`, `evidencias` o `evidencias.N`. */
const EVIDENCE_ERROR_KEY = /^evidencias?(\.|$)/

export function useReportIncident(context: IncidentDialogContext, onReported: (alreadyReported: boolean) => void) {
  const duringExam = 'origin' in context && context.origin === 'EN_CURSO'
  // El ingreso con retraso es parte del control de ingreso.
  const faultContext = duringExam ? FAULT_CONTEXT.IN_PROGRESS : FAULT_CONTEXT.ENTRY
  const attemptErrors = ATTEMPT_REPORT_ERRORS['flow' in context && context.flow
    ? context.flow
    : REPORT_INCIDENT_FLOW.ENTRY_CONTROL]
  const [blocked, setBlocked] = useState(false)
  const [types, setTypes] = useState<IncidentType[]>([])
  const [loadingTypes, setLoadingTypes] = useState(true)
  const [catalogError, setCatalogError] = useState<string | null>(null)
  const [catalogVersion, setCatalogVersion] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [errors, setErrors] = useState<IncidentFormErrors>({})
  const sending = useRef(false)
  const mounted = useRef(true)

  useEffect(() => {
    mounted.current = true
    return () => { mounted.current = false }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    setLoadingTypes(true)
    setCatalogError(null)
    void incidentService.types(faultContext, controller.signal)
      .then((items) => { if (!controller.signal.aborted) setTypes(items) })
      .catch(() => {
        if (!controller.signal.aborted) setCatalogError('No se pudieron cargar los tipos de falta.')
      })
      .finally(() => { if (!controller.signal.aborted) setLoadingTypes(false) })
    return () => controller.abort()
  }, [catalogVersion, faultContext])

  async function submit(input: IncidentReportInput) {
    if (blocked || sending.current || loadingTypes || catalogError || types.length === 0) return
    const nextErrors: IncidentFormErrors = {}
    const description = input.description.trim()
    if (!types.some((type) => String(type.id_falta) === input.incidentTypeId)) {
      nextErrors.id_tipo_falta = 'Seleccione un tipo de falta.'
    }
    if (description.length < 10 || description.length > 500) {
      nextErrors.descripcion = 'La descripción debe tener entre 10 y 500 caracteres.'
    }
    const fileProblem = input.evidence.length > MAX_REPORT_FILES
      ? EVIDENCE_MESSAGES.count
      : input.evidence.map(evidenceError).find((problem) => problem !== null)
    if (fileProblem) nextErrors.evidencia = fileProblem
    setErrors(nextErrors)
    setError(null)
    if (Object.keys(nextErrors).length) return

    sending.current = true
    setBusy(true)
    try {
      if ('origin' in context) {
        await incidentService.reportDuringExam(context.examId, context.student.id_estudiante, context.roomId, input)
      } else {
        await incidentService.report(context.examId, context.attemptId, input, context.flow)
      }
      if (mounted.current) onReported(false)
    } catch (cause) {
      if (!mounted.current) return
      if (cause instanceof ApiError && !duringExam && cause.status === 422 && cause.errors.id_intento?.length) {
        onReported(true)
        return
      }
      if (cause instanceof ApiError && cause.status === 422) {
        const evidenceKey = Object.keys(cause.errors).find((key) => EVIDENCE_ERROR_KEY.test(key))
        setErrors({
          id_tipo_falta: cause.errors.id_tipo_falta?.[0],
          descripcion: cause.errors.descripcion?.[0],
          evidencia: evidenceKey ? cause.errors[evidenceKey]?.[0] : undefined,
        })
        setError('Revise los datos del reporte.')
      } else if (cause instanceof ApiError && cause.status === 413) {
        // El servidor descartó la petición entera: no se creó nada y se puede reintentar con menos peso.
        setError(EVIDENCE_MESSAGES.tooLarge)
      } else if (cause instanceof ApiError && cause.isNetworkFailure) {
        setBlocked(duringExam)
        setError(duringExam
          ? 'No se pudo confirmar el envío. Cierre y consulte las incidencias antes de volver a reportar.'
          : attemptErrors.unconfirmed)
      } else if (cause instanceof ApiError && cause.status === 403) {
        setBlocked(duringExam)
        setError(duringExam ? 'No tiene permiso para reportar a este estudiante.' : 'No tiene permiso para reportar este intento.')
      } else if (cause instanceof ApiError && cause.status === 409) {
        setBlocked(duringExam)
        setError(duringExam ? cause.message : attemptErrors.closed)
      } else {
        setBlocked(duringExam)
        setError(duringExam
          ? 'No se pudo confirmar el envío. Cierre y consulte las incidencias antes de volver a reportar.'
          : 'No se pudo enviar el reporte. Intente nuevamente.')
      }
    } finally {
      sending.current = false
      if (mounted.current) setBusy(false)
    }
  }

  return {
    types, loadingTypes, catalogError, busy, blocked, error, errors, submit,
    retryTypes: () => setCatalogVersion((value) => value + 1),
  }
}
