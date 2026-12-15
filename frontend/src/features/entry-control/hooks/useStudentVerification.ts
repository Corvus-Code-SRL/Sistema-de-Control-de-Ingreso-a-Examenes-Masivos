import { useEffect, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { entryControlService } from '../services/entryControlService'
import type { CurrentRejectedAttempt, EntryActionInput, RejectionReason, StudentMatch, Verification, VerificationInput } from '../types/entry-control.types'
import { normalizeCiInput } from '@/lib/ci'
import { digitsOnly, isValidCi, isValidSis, SIS_LENGTH } from '../utils/identificationValidation'
import { useEntryRoomWarning } from './useEntryRoomWarning'
import { toManualRejection, toRejectedAttempt, withManualRejection, withReported } from '../utils/rejectedAttempt'

export function useStudentVerification(examId: number, roomId: number | null, onChange: () => void) {
  const [sis, setSis] = useState('')
  const [ci, setCi] = useState('')
  const [name, setName] = useState('')
  const [result, setResult] = useState<Verification | null>(null)
  const [rejectedAttempt, setRejectedAttempt] = useState<CurrentRejectedAttempt | null>(null)
  const [busy, setBusy] = useState<'verify' | 'confirm' | 'reject' | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const roomWarning = useEntryRoomWarning()

  useEffect(() => { setResult(null); setError(null); setRejectedAttempt(null) }, [roomId])

  function reset() {
    setSis('')
    setCi('')
    setName('')
    setResult(null)
    setRejectedAttempt(null)
    setError(null)
  }

  function changeSis(value: string) {
    setSis(digitsOnly(value, SIS_LENGTH))
    setResult(null)
    setRejectedAttempt(null)
    setError(null)
  }

  function changeCi(value: string) {
    setCi(normalizeCiInput(value))
    setResult(null)
    setRejectedAttempt(null)
    setError(null)
  }

  /** El nombre buscado no es un dato de la verificación: solo se conserva en el campo hasta verificar. */
  function changeName(value: string) {
    setName(value)
  }

  function choose(student: StudentMatch) {
    setSis(digitsOnly(student.cod_sis, SIS_LENGTH))
    setResult(null)
    setRejectedAttempt(null)
    setError(null)
  }

  function input(): VerificationInput | null {
    if (!roomId) {
      setError('Seleccione un ambiente de control.')
      return null
    }
    if (!sis && !ci) {
      setError('Ingrese un código SIS o un CI.')
      return null
    }
    if (sis && !isValidSis(sis)) {
      setError('El código SIS debe tener exactamente 9 dígitos.')
      return null
    }
    if (!isValidCi(ci)) {
      setError('El CI no tiene un formato válido. Ejemplos: 7894561 o 7894561-1B.')
      return null
    }
    return { id_ambiente: roomId, ...(sis ? { cod_sis: sis } : {}), ...(ci ? { ci } : {}) }
  }

  function applyVerdict(verdict: Verification, selectedRoomId: number) {
    setResult(verdict)
    setRejectedAttempt(toRejectedAttempt(verdict, selectedRoomId))
    if (!verdict.autorizado && verdict.id_intento) onChange()
  }

  async function verify() {
    const payload = input()
    if (!payload) return
    setBusy('verify')
    setError(null)
    setNotice(null)
    setRejectedAttempt(null)
    try {
      applyVerdict(await entryControlService.verify(examId, payload), payload.id_ambiente)
    } catch (cause) {
      setResult(null)
      setError(cause instanceof Error ? cause.message : 'No se pudo verificar al estudiante.')
    } finally {
      setBusy(null)
    }
  }

  function actionInput(studentId: number, selectedRoomId: number): EntryActionInput {
    return { id_estudiante: studentId, id_ambiente: selectedRoomId, ...(ci ? { ci } : {}) }
  }

  async function confirm(confirmRoomWarning = false) {
    if (!result?.autorizado || !result.estudiante || !roomId) return
    setBusy('confirm')
    setError(null)
    try {
      await entryControlService.confirm(examId, {
        ...actionInput(result.estudiante.id_estudiante, roomId),
        ...(confirmRoomWarning ? { confirmar_aviso_ambiente: true } : {}),
      })
      setNotice(`Ingreso registrado: ${result.estudiante.nombre_completo}.`)
      reset()
      onChange()
    } catch (cause) {
      if (!roomWarning.capture(cause, () => void confirm(true))) await handleConfirmError(cause)
    } finally {
      setBusy(null)
    }
  }

  async function handleConfirmError(cause: unknown) {
    if (cause instanceof ApiError && cause.status === 409) {
      const payload = input()
      if (payload) {
        try {
          applyVerdict(await entryControlService.verify(examId, payload), payload.id_ambiente)
        } catch { /* Conserva el error original. */ }
      }
    }
    setError(cause instanceof Error ? cause.message : 'No se pudo registrar el ingreso.')
  }

  async function reject(motivo: RejectionReason, observacion: string): Promise<CurrentRejectedAttempt | null> {
    if (!result?.autorizado || !result.estudiante || !roomId) return null
    setBusy('reject')
    setError(null)
    try {
      const rejected = await entryControlService.reject(examId, {
        ...actionInput(result.estudiante.id_estudiante, roomId),
        motivo, observacion: observacion.trim() || undefined,
      })
      if (!rejected.registrado || !rejected.id_intento) {
        throw new Error('No se pudo registrar el rechazo. Verifique nuevamente al estudiante.')
      }
      const attempt = toManualRejection(rejected, result.estudiante, roomId)
      setRejectedAttempt(attempt)
      setResult(withManualRejection(result, attempt))
      setNotice('Intento rechazado y registrado.')
      onChange()
      return attempt
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudo registrar el rechazo.')
      return null
    } finally {
      setBusy(null)
    }
  }

  function markReported(attemptId: number) {
    setRejectedAttempt((current) => current?.attemptId === attemptId ? { ...current, reported: true } : current)
    setResult((current) => withReported(current, attemptId))
  }

  return { sis, ci, name, result, rejectedAttempt, busy, error, notice, roomWarning, setNotice, changeSis, changeCi, changeName, choose, verify, confirm, reject, reset, markReported }
}
