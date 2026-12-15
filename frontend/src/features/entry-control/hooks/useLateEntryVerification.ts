import { useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { throttleWaitSeconds } from '@/lib/throttle'
import { LATE_ENTRY_MESSAGES } from '../components/lateEntryMessages'
import { lateEntryService } from '../services/lateEntryService'
import type { CurrentRejectedAttempt, StudentMatch } from '../types/entry-control.types'
import type {
  LateEntryActionInput, LateEntryRequest, LateEntryVerification, LateEntryVerificationInput,
} from '../types/late-entry.types'
import { normalizeCiInput } from '@/lib/ci'
import { digitsOnly, isValidCi, isValidSis, SIS_LENGTH } from '../utils/identificationValidation'
import { useEntryRoomWarning } from './useEntryRoomWarning'
import { toManualRejection, toRejectedAttempt, withManualRejection, withReported } from '../utils/rejectedAttempt'

type Busy = 'verify' | 'request' | 'register' | 'reject'

/** Motivo del rechazo manual desde el resultado, el mismo del control de ingreso (HU-032). */
const MANUAL_REJECTION_REASON = 'DECISION_CONTROLADOR'

/** Ante un 429 (RNF-03) pide esperar, en español, en lugar del texto del servidor. */
function messageOf(cause: unknown, fallback: string): string {
  if (cause instanceof ApiError && cause.isTooManyRequests) {
    return LATE_ENTRY_MESSAGES.throttled(throttleWaitSeconds(cause))
  }
  return cause instanceof Error && cause.message !== '' ? cause.message : fallback
}

/**
 * Verificación y escritura del ingreso con retraso. `controlRoomId` es el ambiente de control: el
 * del auxiliar o el que elige el docente. Se envía al verificar, y un resultado negativo deja ahí
 * el intento para poder reportarlo, como en HU-032. El docente elige aparte el ambiente al registrar.
 * Un 409 (examen cerrado, tiempo cumplido, solicitud pendiente, ingreso duplicado u otro examen sin
 * confirmar) avisa con `onConflict` y vuelve a verificar, para que el resultado muestre el estado
 * real del estudiante.
 */
export function useLateEntryVerification(
  examId: number,
  controlRoomId: number | null,
  onConflict: () => void
) {
  const [sis, setSis] = useState('')
  const [ci, setCi] = useState('')
  const [name, setName] = useState('')
  // CI con el que se verificó: la tarjeta del resultado lo sigue mostrando aunque el campo ya se haya limpiado.
  const [presentedCi, setPresentedCi] = useState('')
  const [result, setResult] = useState<LateEntryVerification | null>(null)
  const [sentRequest, setSentRequest] = useState<LateEntryRequest | null>(null)
  const [rejectedAttempt, setRejectedAttempt] = useState<CurrentRejectedAttempt | null>(null)
  const [busy, setBusy] = useState<Busy | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const roomWarning = useEntryRoomWarning()

  function clearResult() {
    setResult(null)
    setPresentedCi('')
    setSentRequest(null)
    setRejectedAttempt(null)
    setError(null)
  }

  function applyVerdict(verdict: LateEntryVerification, roomId: number, presented: string) {
    setResult(verdict)
    setPresentedCi(presented)
    setRejectedAttempt(toRejectedAttempt(verdict, roomId))
  }

  function reset() {
    setSis('')
    setCi('')
    setName('')
    clearResult()
  }

  function changeSis(value: string) {
    setSis(digitsOnly(value, SIS_LENGTH))
    clearResult()
  }

  function changeCi(value: string) {
    setCi(normalizeCiInput(value))
    clearResult()
  }

  /** El nombre buscado no es un dato de la verificación: solo se conserva en el campo hasta verificar. */
  function changeName(value: string) {
    setName(value)
  }

  /** Una sugerencia completa el campo desde el que se eligió, como en el control de ingreso. */
  function choose(student: StudentMatch) {
    setSis(digitsOnly(student.cod_sis, SIS_LENGTH))
    clearResult()
  }

  function verificationInput(): LateEntryVerificationInput | null {
    if (!isValidSis(sis)) {
      setError(LATE_ENTRY_MESSAGES.sisRequired)
      return null
    }
    if (!isValidCi(ci)) {
      setError(LATE_ENTRY_MESSAGES.ciInvalid)
      return null
    }
    if (controlRoomId === null) {
      setError(LATE_ENTRY_MESSAGES.controlRoomRequired)
      return null
    }

    return { cod_sis: sis, ...(ci ? { ci } : {}), id_ambiente: controlRoomId }
  }

  async function refreshVerdict(payload: LateEntryVerificationInput) {
    try {
      applyVerdict(await lateEntryService.verify(examId, payload), payload.id_ambiente, payload.ci ?? '')
    } catch (cause) {
      setResult(null)
      setRejectedAttempt(null)
      if (cause instanceof ApiError && cause.status === 409) onConflict()
    }
  }

  async function verify() {
    const payload = verificationInput()
    if (!payload) return
    setBusy('verify')
    setError(null)
    setNotice(null)
    setSentRequest(null)
    setRejectedAttempt(null)
    try {
      applyVerdict(await lateEntryService.verify(examId, payload), payload.id_ambiente, payload.ci ?? '')
    } catch (cause) {
      setResult(null)
      setError(messageOf(cause, LATE_ENTRY_MESSAGES.verifyFailed))
      if (cause instanceof ApiError && cause.status === 409) onConflict()
    } finally {
      setBusy(null)
    }
  }

  function actionInput(roomId: number, confirmOtherExam: boolean, confirmRoom: boolean): LateEntryActionInput | null {
    const student = result?.autorizado ? result.estudiante : null
    if (!student) return null

    return {
      id_estudiante: student.id_estudiante,
      id_ambiente: roomId,
      ...(ci ? { ci } : {}),
      ...(confirmOtherExam ? { confirmar_otro_examen: true } : {}),
      ...(confirmRoom ? { confirmar_aviso_ambiente: true } : {}),
    }
  }

  async function handleWriteError(cause: unknown) {
    setError(messageOf(cause, LATE_ENTRY_MESSAGES.actionFailed))
    if (!(cause instanceof ApiError && cause.status === 409)) return
    onConflict()
    const payload = verificationInput()
    if (payload) await refreshVerdict(payload)
  }

  /**
   * El auxiliar pide la autorización del docente desde su ambiente. `confirmOtherExam`: la envía
   * pese a la advertencia de otro examen.
   */
  async function request(confirmOtherExam = false, confirmRoom = false) {
    const payload = controlRoomId === null ? null : actionInput(controlRoomId, confirmOtherExam, confirmRoom)
    if (!payload) return
    setBusy('request')
    setError(null)
    try {
      setSentRequest(await lateEntryService.request(examId, payload))
      // La solicitud ya salió: los campos quedan libres para el siguiente estudiante; la tarjeta sigue en pantalla.
      setSis('')
      setCi('')
      setName('')
    } catch (cause) {
      if (!roomWarning.capture(cause, () => void request(confirmOtherExam, true))) await handleWriteError(cause)
    } finally {
      setBusy(null)
    }
  }

  /** El docente registra directamente en el ambiente elegido, también pese a la advertencia si la confirmó. */
  async function register(roomId: number, confirmOtherExam = false, confirmRoom = false) {
    const payload = actionInput(roomId, confirmOtherExam, confirmRoom)
    const name = result?.estudiante?.nombre_completo ?? ''
    if (!payload) return
    setBusy('register')
    setError(null)
    try {
      const registration = await lateEntryService.register(examId, payload)
      reset()
      setNotice(LATE_ENTRY_MESSAGES.registered(name, registration.hora_ingreso))
    } catch (cause) {
      if (!roomWarning.capture(cause, () => void register(roomId, confirmOtherExam, true))) await handleWriteError(cause)
    } finally {
      setBusy(null)
    }
  }

  /**
   * Rechazo manual de un resultado que autoriza (con la advertencia de otro examen): registra el
   * intento y lo devuelve para abrir el reporte, como «Rechazar» en el control de ingreso.
   */
  async function reject(): Promise<CurrentRejectedAttempt | null> {
    const student = result?.autorizado ? result.estudiante : null
    if (!result || !student || controlRoomId === null) return null
    setBusy('reject')
    setError(null)
    try {
      const rejected = await lateEntryService.rejectEntry(examId, {
        id_estudiante: student.id_estudiante,
        id_ambiente: controlRoomId,
        ...(ci ? { ci } : {}),
        motivo: MANUAL_REJECTION_REASON,
      })
      const attempt = toManualRejection(rejected, student, controlRoomId)
      setRejectedAttempt(attempt)
      setResult(withManualRejection(result, attempt))
      setNotice(LATE_ENTRY_MESSAGES.attemptRejected)
      return attempt
    } catch (cause) {
      await handleWriteError(cause)
      return null
    } finally {
      setBusy(null)
    }
  }

  function markReported(attemptId: number) {
    setRejectedAttempt((current) => current?.attemptId === attemptId ? { ...current, reported: true } : current)
    setResult((current) => withReported(current, attemptId))
  }

  return {
    sis, ci, name, presentedCi, result, sentRequest, rejectedAttempt, busy, error, notice, roomWarning,
    changeSis, changeCi, changeName, choose, verify, request, register, reject, reset, setNotice, markReported,
  }
}
