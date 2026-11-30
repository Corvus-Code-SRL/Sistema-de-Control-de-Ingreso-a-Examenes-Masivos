import { describe, expect, it } from 'vitest'
import type { RosterStudentLink } from '../types/identityLinkRequest.types'
import { filterStudents, stateDetail } from './linkStates'

function student(overrides: Partial<RosterStudentLink>): RosterStudentLink {
  return {
    id_estudiante: 1,
    cod_sis: '202240019',
    nombre_completo: 'Mamani Quispe, Diego',
    correo_destino: '202240019@est.umss.edu',
    estado: 'PENDIENTE',
    registrado_en: null,
    fecha_envio: null,
    vence_en: null,
    enlace_vencido: false,
    solicitado_por_otro: false,
    ...overrides,
  }
}

describe('stateDetail', () => {
  it('explica cada estado sin tokens ni enlaces', () => {
    expect(stateDetail(student({}))).toBe('Todavía no se le envió')
    expect(stateDetail(student({ enlace_vencido: true, vence_en: '2026-11-26T15:00:00Z' }))).toBe(
      'Su enlace venció el 26/11 sin registrarse'
    )
    expect(stateDetail(student({ estado: 'REGISTRADO', registrado_en: '2026-11-25T15:00:00Z' }))).toBe('Registró el 25/11')
    expect(
      stateDetail(student({ estado: 'ENLACE_VIGENTE', vence_en: '2026-12-03T15:00:00Z', solicitado_por_otro: true }))
    ).toBe('Vence el 03/12 · lo pidió otro docente')
    expect(stateDetail(student({ estado: 'ERROR_ENVIO', fecha_envio: '2026-11-27T15:00:00Z' }))).toBe(
      'El correo no se pudo enviar el 27/11'
    )
    expect(stateDetail(student({ estado: 'EN_COLA' }))).toBe('Saldrá en los próximos minutos')
  })
})

describe('filterStudents', () => {
  it('filtra por estado y «Todos» deja la lista igual', () => {
    const list = [student({ id_estudiante: 1 }), student({ id_estudiante: 2, estado: 'REGISTRADO' })]

    expect(filterStudents(list, 'TODOS')).toHaveLength(2)
    expect(filterStudents(list, 'REGISTRADO').map((item) => item.id_estudiante)).toEqual([2])
  })
})
