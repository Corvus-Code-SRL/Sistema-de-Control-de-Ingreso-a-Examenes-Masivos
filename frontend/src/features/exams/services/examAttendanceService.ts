import { apiClient } from '@/lib/api-client'
import type {
  ExamAttendanceDetailResponse,
  ExamAttendanceExam,
  ExamAttendanceFilters,
} from '../types/examAttendance.types'

export const examAttendanceService = {
  async listAttendanceExams(signal?: AbortSignal): Promise<ExamAttendanceExam[]> {
    const response = await apiClient<{ data: ExamAttendanceExam[] }>('/examenes/seguimiento-ingreso', { signal })
    return response.data
  },

  getAttendance(
    examId: number,
    { q, carrera, ambiente, habilitacion, estado_ingreso, tipo_estudiante, page }: ExamAttendanceFilters = {},
    signal?: AbortSignal,
  ): Promise<ExamAttendanceDetailResponse> {
    return apiClient<ExamAttendanceDetailResponse>(`/examenes/${examId}/seguimiento-ingreso`, {
      query: { q: q?.trim() || undefined, carrera, ambiente, habilitacion, estado_ingreso, tipo_estudiante, page },
      signal,
    })
  },
}
