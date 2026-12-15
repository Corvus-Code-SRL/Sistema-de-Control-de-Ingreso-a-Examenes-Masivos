import { afterEach, describe, expect, it, vi } from 'vitest'
import { getAssistantCourses } from './assistantGroupsService'
import { makeGroup, makeSubject } from '@/test/fixtures'
import { mockApi } from '@/test/http'

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('getAssistantCourses', () => {
  it('convierte cada elemento en un curso y los ordena por materia y número de grupo', async () => {
    mockApi([
      {
        matches: (url) => /\/auxiliar\/grupos$/.test(url),
        body: {
          data: [
            { grupo: makeGroup({ id_grupo: 3, num_grupo: '10' }), materia: makeSubject({ nombre: 'Cálculo II' }) },
            { grupo: makeGroup({ id_grupo: 2, num_grupo: '2' }), materia: makeSubject({ nombre: 'Cálculo II' }) },
            { grupo: makeGroup({ id_grupo: 1, num_grupo: '1' }), materia: makeSubject({ nombre: 'Álgebra' }) },
          ],
        },
      },
    ])

    const courses = await getAssistantCourses()

    expect(courses.map((course) => course.group.id_grupo)).toEqual([1, 2, 3])
    expect(courses[0].subject.nombre).toBe('Álgebra')
  })
})
