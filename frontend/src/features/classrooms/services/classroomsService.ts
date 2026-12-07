import { apiClient, apiPost } from '@/lib/api-client'
import type {
  Classroom,
  ClassroomFormState,
  ClassroomListResponse,
  ClassroomResponse,
  ClassroomsPage
} from '../types/classroom.types'

/**
 * Obtiene una página del catálogo institucional de ambientes; el tamaño de página lo fija el servidor.
 */
export async function getClassrooms(page: number, signal?: AbortSignal): Promise<ClassroomsPage> {
  const response = await apiClient<ClassroomListResponse>('/ambientes', {
    query: { page },
    signal
  })

  return {
    classrooms: response.data,
    page: response.meta.current_page,
    perPage: response.meta.per_page,
    total: response.meta.total,
    totalPages: response.meta.last_page
  }
}

/**
 * Registra un nuevo ambiente en el catálogo institucional.
 */
export async function createClassroom(data: ClassroomFormState): Promise<Classroom> {
  const response = await apiPost<ClassroomResponse>('/ambientes', {
    nro_aula: data.nro_aula.trim(),
    capacidad: Number(data.capacidad),
    ubicacion: data.ubicacion.trim()
  })

  return response.data
}
