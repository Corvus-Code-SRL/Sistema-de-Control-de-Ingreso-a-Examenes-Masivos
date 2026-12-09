import { apiClient, apiPost } from '@/lib/api-client'
import type { ExamWorkspace, WorkspaceExamsPage, WorkspaceFilters } from '../types/exam-workspace.types'
import type { StudentBenefitCreated } from '../types/student-benefit.types'

/** Exámenes en curso, estudiantes presentes y registro del beneficio (HU-057). */
export const studentBenefitService = {
  exams(page: number, signal?: AbortSignal): Promise<WorkspaceExamsPage> {
    return apiClient('/beneficios/examenes', { query: { page }, signal })
  },

  workspace(examId: number, filters: WorkspaceFilters, signal?: AbortSignal) {
    return apiClient<{ data: ExamWorkspace }>(`/beneficios/examenes/${examId}/contexto`, {
      query: { ...filters }, signal,
    })
  },

  register(examId: number, studentId: number): Promise<StudentBenefitCreated> {
    return apiPost<StudentBenefitCreated>(`/examenes/${examId}/estudiantes/${studentId}/beneficios`, {})
  },
}
