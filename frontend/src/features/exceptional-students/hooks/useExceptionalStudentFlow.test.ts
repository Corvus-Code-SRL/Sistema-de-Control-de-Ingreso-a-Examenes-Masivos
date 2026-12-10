import { act, renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-client'
import { NETWORK_MESSAGES } from '@/lib/networkMessages'
import { EXCEPTIONAL_MESSAGES } from '../components/exceptionalStudentMessages'
import { exceptionalStudentService } from '../services/exceptionalStudentService'
import type { ExceptionalExam } from '../types/exceptional-student.types'
import { useExceptionalStudentFlow } from './useExceptionalStudentFlow'

const exam: ExceptionalExam = {
  id_examen: 7,
  nombre_examen: 'Parcial de Cálculo II',
  fecha: '2026-11-20',
  hora_inicio: '08:00',
  estado: 'EN_CURSO'
}

const input = { studentId: 55, reason: 'Convalidación aprobada', groupId: 11, careerId: 1, roomId: 21 }

afterEach(() => {
  vi.restoreAllMocks()
})

describe('useExceptionalStudentFlow', () => {
  it.each([
    ['por red, avisa que pudo quedar guardado', new ApiError(0, 'Sin conexión.'), NETWORK_MESSAGES.unconfirmedEntry],
    ['con un 5xx, muestra el mensaje genérico', new ApiError(500, 'Error'), EXCEPTIONAL_MESSAGES.registerFailed]
  ])('si registrar falla %s', async (_case, failure, expected) => {
    vi.spyOn(exceptionalStudentService, 'register').mockRejectedValue(failure)
    const { result } = renderHook(() => useExceptionalStudentFlow(exam, vi.fn()))

    await act(async () => {
      await result.current.register(input)
    })

    expect(result.current.formError).toBe(expected)
  })
})
