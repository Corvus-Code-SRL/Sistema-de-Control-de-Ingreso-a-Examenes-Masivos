import { describe, expect, it } from 'vitest'
import { areaForRole, capabilitiesOf, hasCapability } from './capabilities'

describe('capacidades por rol', () => {
  it('registrar beneficios permite docente, invitado, auxiliar y auxiliar temporal, pero no administrador', () => {
    expect(hasCapability('Docente', 'beneficios.registrar')).toBe(true)
    expect(hasCapability('Invitado', 'beneficios.registrar')).toBe(true)
    expect(hasCapability('Auxiliar', 'beneficios.registrar')).toBe(true)
    expect(hasCapability('Auxiliar temporal', 'beneficios.registrar')).toBe(true)
    expect(hasCapability('Administrador', 'beneficios.registrar')).toBe(false)
    expect(hasCapability(null, 'beneficios.registrar')).toBe(false)
  })

  it('el Docente incluye lo operativo del Auxiliar, salvo lo propio de la auxiliatura', () => {
    const own: string[] = ['asignaciones.consultar', 'asignaciones.horario', 'ingreso.puerta']

    for (const capability of capabilitiesOf('Auxiliar')) {
      expect(hasCapability('Docente', capability)).toBe(!own.includes(capability))
    }
  })

  it('consultar las asignaciones como auxiliar es solo del Auxiliar', () => {
    expect(hasCapability('Auxiliar', 'asignaciones.consultar')).toBe(true)
    expect(hasCapability('Docente', 'asignaciones.consultar')).toBe(false)
    expect(hasCapability('Administrador', 'asignaciones.consultar')).toBe(false)
  })

  it('el Docente puede más que el Auxiliar', () => {
    expect(hasCapability('Docente', 'examenes.gestionar')).toBe(true)
    expect(hasCapability('Auxiliar', 'examenes.gestionar')).toBe(false)
    expect(hasCapability('Auxiliar', 'grupos.gestionar')).toBe(false)
  })

  it('el Auxiliar opera el ingreso', () => {
    expect(hasCapability('Auxiliar', 'ingreso.operar')).toBe(true)
  })

  it('la administración es solo del Administrador', () => {
    expect(hasCapability('Administrador', 'administracion.gestionar')).toBe(true)
    expect(hasCapability('Docente', 'administracion.gestionar')).toBe(false)
    expect(hasCapability('Auxiliar', 'administracion.gestionar')).toBe(false)
  })

  it('la Central de Riesgo la consultan el Docente y el Administrador, no el Auxiliar', () => {
    expect(hasCapability('Docente', 'riesgo.consultar')).toBe(true)
    expect(hasCapability('Administrador', 'riesgo.consultar')).toBe(true)
    expect(hasCapability('Auxiliar', 'riesgo.consultar')).toBe(false)
    expect(hasCapability(null, 'riesgo.consultar')).toBe(false)
  })

  it('un rol desconocido o ausente no concede nada', () => {
    expect(capabilitiesOf('Rol inexistente')).toEqual([])
    expect(capabilitiesOf(null)).toEqual([])
    expect(hasCapability(undefined, 'ingreso.operar')).toBe(false)
  })

  it('el área sale del rol', () => {
    expect(areaForRole('Administrador')).toBe('administrador')
    expect(areaForRole('Docente')).toBe('docente')
    expect(areaForRole('Auxiliar')).toBe('auxiliar')
    expect(areaForRole('Invitado')).toBe('docente')
    expect(areaForRole(null)).toBe('docente')
  })
})

describe('seguimiento de ingreso (HU-066)', () => {
  it.each(['Docente', 'Invitado', 'Auxiliar', 'Auxiliar temporal'])('concede la capacidad a %s', (role) => {
    expect(hasCapability(role, 'examenes.consultar-seguimiento-ingreso')).toBe(true)
  })

  it.each(['Administrador', 'Estudiante', null])('deniega la capacidad a %s', (role) => {
    expect(hasCapability(role, 'examenes.consultar-seguimiento-ingreso')).toBe(false)
  })
})

describe('Auxiliar temporal (HU-067)', () => {
  it('conserva sus capacidades de puerta y suma el seguimiento y el reporte de incidencias', () => {
    expect([...capabilitiesOf('Auxiliar temporal')].sort()).toEqual([
      'asignaciones.horario',
      'beneficios.registrar',
      'examenes.consultar-seguimiento-ingreso',
      'incidencias.registrar',
      'ingreso.operar',
      'ingreso.puerta',
    ])
  })

  it('no revisa incidencias ni tiene grupos, asignaciones ni Central de Riesgo', () => {
    for (const capability of [
      'incidencias.revisar',
      'grupos.gestionar',
      'asignaciones.consultar',
      'riesgo.consultar',
      'examenes.gestionar',
      'administracion.gestionar',
      'auxiliares.temporales',
    ] as const) {
      expect(hasCapability('Auxiliar temporal', capability)).toBe(false)
    }
  })

  it('trabaja en el área del auxiliar', () => {
    expect(areaForRole('Auxiliar temporal')).toBe('auxiliar')
  })

  it('crear auxiliares temporales es del Docente y del Invitado, no del Auxiliar ni del Administrador', () => {
    expect(hasCapability('Docente', 'auxiliares.temporales')).toBe(true)
    expect(hasCapability('Invitado', 'auxiliares.temporales')).toBe(true)
    expect(hasCapability('Auxiliar', 'auxiliares.temporales')).toBe(false)
    expect(hasCapability('Administrador', 'auxiliares.temporales')).toBe(false)
  })
})
