import { apiClient } from '@/lib/api-client'
import type {
  ExamAttendanceDetailResponse,
  ExamAttendanceExam,
  ExamAttendanceFilters,
  ExamAttendanceSummary,
} from '../types/examAttendance.types'

export const examAttendanceService = {
  async listAttendanceExams(signal?: AbortSignal): Promise<ExamAttendanceExam[]> {
    const response = await apiClient<{ data: ExamAttendanceExam[] }>('/examenes/seguimiento-ingreso', { signal })
    return response.data
  },

  async getSummary(examId: number, signal?: AbortSignal): Promise<ExamAttendanceSummary> {
    const response = await apiClient<{ data: ExamAttendanceSummary }>(
      `/examenes/${examId}/seguimiento-ingreso/resumen`, { signal },
    )
    return response.data
  },

  getAttendance(
    examId: number,
    { q, carrera, ambiente, habilitacion, estado_ingreso, tipo_estudiante, expulsados, page }: ExamAttendanceFilters = {},
    signal?: AbortSignal,
  ): Promise<ExamAttendanceDetailResponse> {
    return apiClient<ExamAttendanceDetailResponse>(`/examenes/${examId}/seguimiento-ingreso`, {
      query: { q: q?.trim() || undefined, carrera, ambiente, habilitacion, estado_ingreso, tipo_estudiante, expulsados, page },
      signal,
    })
  },
}
