import { apiClient } from '@/lib/api-client'
import type { Course, Group } from '../types/group.types'
import type { SubjectCareer } from '@/features/subjects'

/** Un elemento de `GET /auxiliar/grupos`: el grupo y su par materia-carrera. */
interface AssistantGroupItem {
  grupo: Group
  materia: SubjectCareer
}

/**
 * Grupos a los que está incorporado el Auxiliar en el período vigente (solo lectura).
 *
 * La API ya los devuelve filtrados y con su materia: aquí solo se ordenan como en «Mis grupos» del docente.
 */
export async function getAssistantCourses(signal?: AbortSignal): Promise<Course[]> {
  const response = await apiClient<{ data: AssistantGroupItem[] }>('/auxiliar/grupos', { signal })

  return response.data
    .map((item): Course => ({ group: item.grupo, subject: item.materia }))
    .sort(compareCourses)
}

function compareCourses(a: Course, b: Course): number {
  const bySubject = a.subject.nombre.localeCompare(b.subject.nombre, 'es')

  if (bySubject !== 0) return bySubject

  return a.group.num_grupo.localeCompare(b.group.num_grupo, 'es', { numeric: true })
}
