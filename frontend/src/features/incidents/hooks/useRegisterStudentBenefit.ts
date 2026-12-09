import { useCallback, useRef, useState } from 'react'
import { ApiError } from '@/lib/api-client'
import { STUDENT_BENEFIT_MESSAGES } from '../components/studentBenefitMessages'
import { studentBenefitService } from '../services/studentBenefitService'

/** Registra un beneficio sin doble envío; devuelve el mensaje de éxito o el motivo por el que no se registró. */
export function useRegisterStudentBenefit() {
  const [pending, setPending] = useState(false)
  const running = useRef(false)

  const register = useCallback(async (examId: number, studentId: number) => {
    if (running.current) return { ok: false as const, message: '', stale: false }
    running.current = true
    setPending(true)
    try {
      const created = await studentBenefitService.register(examId, studentId)
      return { ok: true as const, message: created.mensaje || STUDENT_BENEFIT_MESSAGES.registered }
    } catch (cause) {
      const known = cause instanceof ApiError && !cause.isServerError
      return {
        ok: false as const,
        message: known ? cause.message : STUDENT_BENEFIT_MESSAGES.failed,
        // 403, 404 o 409: el examen o el estudiante ya no cumple; hay que refrescar la lista.
        stale: known && [403, 404, 409].includes(cause.status),
      }
    } finally {
      running.current = false
      setPending(false)
    }
  }, [])

  return { register, pending }
}
