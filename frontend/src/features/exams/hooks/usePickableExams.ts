import { useCallback, useMemo } from 'react'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { examsService } from '../services/examsService'
import type { Exam, ExamStatus } from '../types/exams.types'

/**
 * Exámenes que el docente creó y que están en alguno de los estados dados, del más próximo al más lejano.
 *
 * GET /examenes no pagina: devuelve todos los del docente, así que el filtro por estado y por creador se hace aquí
 * sin perder ninguno.
 */
export function usePickableExams(states: readonly ExamStatus[]) {
  const resource = useAsyncResource<Exam[]>(
    useCallback((signal) => examsService.listExams(signal), []),
    []
  )

  const exams = useMemo(
    () => (resource.data ?? []).filter((exam) => exam.es_creador && states.includes(exam.estado)),
    [resource.data, states]
  )

  return {
    exams,
    isLoading: resource.status === 'loading',
    isEmpty: resource.status === 'success' && exams.length === 0,
    error: resource.error,
    reload: resource.reload,
  }
}
