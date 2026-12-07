import { useCallback } from 'react'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { getClassrooms } from '../services/classroomsService'
import type { ClassroomsPage } from '../types/classroom.types'

const EMPTY_PAGE: ClassroomsPage = { classrooms: [], page: 1, perPage: 10, total: 0, totalPages: 1 }

/** Una página del catálogo de ambientes; la pagina el servidor, que fija cuántos van por página. */
export function useClassrooms(page: number) {
  const resource = useAsyncResource<ClassroomsPage>(
    useCallback((signal) => getClassrooms(page, signal), [page]),
    [page]
  )

  return {
    data: resource.data ?? EMPTY_PAGE,
    status: resource.status,
    error: resource.error,
    reload: resource.reload
  }
}
