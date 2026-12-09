import { Clock, DoorOpen } from 'lucide-react'
import { describe, expect, it } from 'vitest'
import { capabilitiesOf } from '@/features/auth'
import type { NavSection } from './navigation'
import { findActiveItem, visibleSections } from './navigationSelectors'

type RoleName = 'Administrador' | 'Docente' | 'Auxiliar'

function activeItemId(role: RoleName, pathname: string): string | null {
  return findActiveItem(visibleSections(capabilitiesOf(role)), pathname)?.itemId ?? null
}

describe('menú del Auxiliar temporal (HU-067)', () => {
  it('ve sus exámenes, seguimiento, las operaciones de puerta y el reporte de incidencias', () => {
    const items = visibleSections(capabilitiesOf('Auxiliar temporal')).flatMap((section) =>
      section.items.map((item) => item.label)
    )

    expect(items).toEqual([
      'Mis exámenes',
      'Control de ingreso',
      'Seguimiento de ingreso',
      'Control del examen',
      'Registrar estudiante con beneficio',
      'Reportar incidencia',
      'Registrar estudiante con retraso'
    ])
  })

  it('el Auxiliar conserva «Mis grupos» y las secciones de incidencias; el temporal solo ve «Reportar incidencia»', () => {
    const items = visibleSections(capabilitiesOf('Auxiliar')).flatMap((section) =>
      section.items.map((item) => item.label)
    )

    expect(items).toEqual(
      expect.arrayContaining(['Mis grupos', 'Registrar estudiante con beneficio', 'Reportar incidencia'])
    )
  })

  it('el Docente no ve las secciones del Auxiliar', () => {
    const ids = visibleSections(capabilitiesOf('Docente')).map((section) => section.id)

    expect(ids).not.toContain('assistant-exams')
    expect(ids).not.toContain('assistant-entry-and-reports')
  })
})

describe('findActiveItem', () => {
  it.each([
    ['/materias', 'teacher-subjects'],
    ['/carreras/3/materias/7/grupos', 'teacher-subjects'],
    ['/mis-cursos', 'teacher-my-groups'],
    ['/cursos/5', 'teacher-my-groups'],
    ['/grupos/5', 'teacher-my-groups'],
    ['/grupos/5/editar', 'teacher-my-groups'],
    ['/grupos/5/nomina', 'teacher-my-groups'],
    ['/cargar-nomina', 'teacher-upload-roster'],
    ['/grupos/5/examenes', 'teacher-my-groups'],
    ['/grupos/5/auxiliares', 'teacher-my-groups'],
    ['/mis-auxiliares', 'teacher-my-assistants'],
    ['/examenes/programados', 'teacher-scheduled-exams'],
    ['/examenes/12', 'teacher-scheduled-exams'],
    ['/examenes/editar', 'teacher-edit-exam'],
    ['/examenes/12/editar', 'teacher-edit-exam'],
    ['/examenes/auxiliares', 'teacher-enable-assistant'],
    ['/examenes/12/auxiliares', 'teacher-enable-assistant'],
    ['/examenes/nuevo', 'teacher-create-exam'],
    ['/control-ingreso', 'teacher-entry-control'],
    ['/examenes/12/control-ingreso', 'teacher-entry-control'],
    ['/examenes/control', 'teacher-exam-control'],
    ['/examenes/12/seguimiento-ingreso', 'teacher-exam-attendance'],
    ['/incidencias', 'teacher-incident-reports'],
    ['/central-riesgo', 'teacher-risk-query'],
    ['/central-riesgo/9941', 'teacher-risk-query']
  ])('docente: %s resalta %s', (pathname, expected) => {
    expect(activeItemId('Docente', pathname)).toBe(expected)
  })

  it.each([
    ['/cuentas/nueva', 'admin-register-account'],
    ['/cuentas/roles', 'admin-change-role'],
    ['/cuentas/00000000-0000-4000-8000-000000000011', 'admin-change-role'],
    ['/cuentas/contrasenas', 'admin-reset-password'],
    ['/materias/catalogo', 'admin-academic-catalog'],
    ['/materias/asignaciones', 'admin-assign-subject'],
    ['/ambientes', 'admin-register-classroom'],
    ['/central-riesgo', 'admin-risk-query'],
    ['/central-riesgo/9941', 'admin-risk-query'],
    ['/rectificar-registro', 'admin-risk-rectify'],
    ['/rectificar-registro/9941', 'admin-risk-rectify']
  ])('administrador: %s resalta %s', (pathname, expected) => {
    expect(activeItemId('Administrador', pathname)).toBe(expected)
  })

  it.each([
    ['/mis-examenes', 'assistant-my-exams'],
    ['/control-ingreso', 'assistant-entry-control'],
    ['/examenes/3/control-ingreso', 'assistant-entry-control'],
    ['/examenes/control', 'assistant-exam-control'],
    ['/examenes/3/seguimiento-ingreso', 'assistant-exam-attendance']
  ])('auxiliar: %s resalta %s', (pathname, expected) => {
    expect(activeItemId('Auxiliar', pathname)).toBe(expected)
  })

  it('devuelve también la sección que contiene la entrada activa', () => {
    const sections = visibleSections(capabilitiesOf('Docente'))

    expect(findActiveItem(sections, '/grupos/5/editar')).toEqual({
      sectionId: 'teacher-groups',
      itemId: 'teacher-my-groups'
    })
  })

  it('una ruta que ninguna entrada reclama no resalta nada', () => {
    expect(activeItemId('Docente', '/ruta-desconocida')).toBeNull()
    expect(activeItemId('Auxiliar', '/materias')).toBeNull()
  })

  it('no confunde rutas que solo comparten el comienzo del texto', () => {
    expect(activeItemId('Docente', '/materiasX')).toBeNull()
    expect(activeItemId('Docente', '/mis-cursos-viejos')).toBeNull()
  })

  it('la entrada más específica gana a la que cubre toda una raíz', () => {
    // /examenes/nuevo también cae bajo /examenes/:examId/*, pero tiene más segmentos fijos.
    expect(activeItemId('Docente', '/examenes/nuevo')).toBe('teacher-create-exam')
    expect(activeItemId('Docente', '/examenes/7/control-ingreso')).toBe('teacher-entry-control')
  })

  it('una entrada deshabilitada nunca es la activa, aunque declare patrones', () => {
    const navigation: NavSection[] = [
      {
        id: 'section',
        label: 'Sección',
        icon: DoorOpen,
        capability: 'examenes.gestionar',
        items: [
          {
            id: 'pending',
            label: 'Pendiente',
            icon: Clock,
            capability: 'examenes.gestionar',
            matches: ['/examenes/:examId/*']
          }
        ]
      }
    ]

    expect(findActiveItem(navigation, '/examenes/4/editar')).toBeNull()
  })

  it('a igual especificidad gana la entrada declarada primero', () => {
    const navigation: NavSection[] = [
      {
        id: 'section',
        label: 'Sección',
        icon: DoorOpen,
        capability: 'examenes.gestionar',
        items: ['first', 'second'].map((id) => ({
          id,
          label: id,
          icon: Clock,
          capability: 'examenes.gestionar' as const,
          to: '/misma'
        }))
      }
    ]

    expect(findActiveItem(navigation, '/misma')?.itemId).toBe('first')
  })
})
