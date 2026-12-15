import { describe, expect, it } from 'vitest'
import { capabilitiesOf } from '@/features/auth'
import { NAVIGATION } from './navigation'
import { visibleSections } from './navigationSelectors'

type RoleName = 'Administrador' | 'Docente' | 'Auxiliar' | 'Invitado' | 'Auxiliar temporal'

/** El menú de un rol como lo vería su usuario: secciones y, dentro, [etiqueta, destino]. */
function menuOf(role: RoleName) {
  return visibleSections(capabilitiesOf(role)).map((section) => ({
    label: section.label,
    items: section.items.map((item) => [item.label, item.to] as const)
  }))
}

describe('NAVIGATION', () => {
  it('los ids de secciones y entradas no se repiten', () => {
    const ids = NAVIGATION.flatMap((section) => [
      section.id,
      ...section.items.map((item) => item.id)
    ])

    expect(new Set(ids).size).toBe(ids.length)
  })

  // Un mismo icono en dos entradas (o en una sección y una de sus entradas) obliga a leer la etiqueta para
  // distinguirlas. La misma acción en dos roles sí comparte icono: cada rol solo ve su menú.
  it.each<RoleName>(['Administrador', 'Docente', 'Auxiliar'])('el menú de %s no repite iconos', (role) => {
    const owners = new Map<unknown, string[]>()
    for (const section of visibleSections(capabilitiesOf(role))) {
      for (const { icon, label } of [section, ...section.items]) {
        owners.set(icon, [...(owners.get(icon) ?? []), label])
      }
    }

    expect([...owners.values()].filter((labels) => labels.length > 1)).toEqual([])
  })

  it('ninguna entrada muestra códigos de historia ni avisos de estado en su texto', () => {
    const labels = NAVIGATION.flatMap((section) => [
      section.label,
      ...section.items.map((item) => item.label)
    ])

    for (const label of labels) {
      expect(label).not.toMatch(/\bHU-?\d+/i)
      expect(label).not.toMatch(/actual|sin ruta/i)
    }
    expect(labels).not.toContain('Inicio')
  })

  it('las insignias son los contadores de invitaciones, incidencias y solicitudes de rectificación pendientes', () => {
    const withBadge = NAVIGATION.flatMap((section) => section.items).filter((item) => item.badge)

    expect(withBadge.map((item) => [item.label, item.badge])).toEqual([
      ['Invitaciones recibidas', 'pendingInvitations'],
      ['Revisar reportes de incidencias', 'pendingIncidents'],
      ['Solicitudes de rectificación', 'pendingRectifications']
    ])
  })
})

describe('menú por capacidades', () => {
  it('administrador: 4 secciones con las entradas y destinos acordados', () => {
    expect(menuOf('Administrador')).toEqual([
      {
        label: 'Cuentas y roles',
        items: [
          ['Registrar cuenta nueva', '/cuentas/nueva'],
          ['Modificar rol', '/cuentas/roles'],
          ['Restablecer contraseña', '/cuentas/contrasenas']
        ]
      },
      {
        label: 'Catálogo académico y ambientes',
        items: [
          ['Catálogo académico', '/materias/catalogo'],
          ['Asignar materia a carrera', '/materias/asignaciones'],
          ['Desvincular materia de carrera', '/catalogo/desvincular-materia'],
          ['Registrar ambiente', '/ambientes']
        ]
      },
      {
        label: 'Central de riesgo',
        items: [
          ['Consultar central', '/central-riesgo'],
          ['Rectificar registro de la central', '/rectificar-registro']
        ]
      },
      {
        label: 'Historial, auditoría y reportes',
        items: [
          ['Bitácora', '/bitacora'],
          ['Generar reporte de bitácora', '/reportes/bitacora'],
          ['Reporte de incidencias', '/reportes/incidencias']
        ]
      }
    ])
  })

  it('docente: 5 secciones con las entradas y destinos acordados', () => {
    expect(menuOf('Docente')).toEqual([
      {
        label: 'Grupos académicos y nóminas',
        items: [
          ['Materias', '/materias'],
          ['Mis grupos', '/mis-cursos'],
          ['Cargar nómina de estudiantes', '/cargar-nomina'],
          ['Mis auxiliares', '/mis-auxiliares'],
          ['Solicitar registro previo', '/registro-previo']
        ]
      },
      {
        label: 'Preparación de exámenes',
        items: [
          ['Programados', '/examenes/programados'],
          ['Registrar examen', '/examenes/nuevo'],
          ['Editar examen', '/examenes/editar'],
          ['Habilitar auxiliar para el examen', '/examenes/auxiliares'],
          ['Invitar docentes colaboradores', '/colaboradores/invitar'],
          ['Invitaciones recibidas', '/invitaciones'],
          ['Cargar lista de habilitados', '/examenes/habilitados'],
          ['Distribuir habilitados', '/examenes/distribucion']
        ]
      },
      {
        label: 'Control de ingreso y examen en curso',
        items: [
          ['Control de ingreso', '/control-ingreso'],
          ['Seguimiento de ingreso', '/examenes/seguimiento-ingreso'],
          ['Control del examen', '/examenes/control'],
          ['Registrar estudiante con retraso', '/retrasos'],
          ['Registrar estudiante con beneficio', '/estudiante-beneficio'],
          ['Registrar estudiante excepcional', '/estudiante-excepcional'],
          ['Reportar incidencia', '/reportar-incidencia']
        ]
      },
      {
        label: 'Central de riesgo',
        items: [
          ['Revisar reportes de incidencias', '/incidencias'],
          ['Central de riesgo', '/central-riesgo'],
          ['Solicitudes de rectificación', '/solicitudes-rectificacion']
        ]
      },
      {
        label: 'Historial de exámenes y reportes',
        items: [
          ['Historial de mis exámenes', '/historial'],
          ['Generar reporte de examen', '/examenes/reportes']
        ]
      }
    ])
  })

  it('auxiliar: 2 secciones con las entradas y destinos acordados', () => {
    expect(menuOf('Auxiliar')).toEqual([
      {
        label: 'Exámenes y grupos',
        items: [
          ['Mis grupos', '/mis-cursos'],
          ['Mis exámenes', '/mis-examenes']
        ]
      },
      {
        label: 'Control de ingreso y reportes',
        items: [
          ['Control de ingreso', '/control-ingreso'],
          ['Seguimiento de ingreso', '/examenes/seguimiento-ingreso'],
          ['Control del examen', '/examenes/control'],
          ['Registrar estudiante con beneficio', '/estudiante-beneficio'],
          ['Reportar incidencia', '/reportar-incidencia'],
          ['Registrar estudiante con retraso', '/retrasos']
        ]
      }
    ])
  })

  it('un rol sin capacidades, o desconocido, no ve ningún menú', () => {
    expect(visibleSections([])).toEqual([])
    expect(visibleSections(capabilitiesOf('Rol inexistente'))).toEqual([])
    expect(visibleSections(capabilitiesOf(null))).toEqual([])
  })

  it('invitado: docencia y revisión de incidencias, sin «Mis auxiliares» ni la Central de riesgo', () => {
    const menu = menuOf('Invitado')
    const entries = menu.flatMap((section) => section.items.map(([label]) => label))

    expect(entries).not.toContain('Mis auxiliares')
    expect(entries).not.toContain('Central de riesgo')
    expect(entries).not.toContain('Invitar docentes colaboradores')
    expect(entries).toEqual(
      expect.arrayContaining([
        'Materias',
        'Registrar examen',
        'Habilitar auxiliar para el examen',
        'Control de ingreso',
        'Seguimiento de ingreso',
        'Control del examen',
        'Registrar estudiante con beneficio',
        'Reportar incidencia',
        'Registrar estudiante con retraso',
        'Revisar reportes de incidencias'
      ])
    )
  })

  it('invitado: su sección de riesgo tiene la revisión de incidencias y las solicitudes de rectificación', () => {
    const risk = menuOf('Invitado').find((section) => section.label === 'Central de riesgo')

    expect(risk?.items).toEqual([
      ['Revisar reportes de incidencias', '/incidencias'],
      ['Solicitudes de rectificación', '/solicitudes-rectificacion']
    ])
  })

  it('«Solicitudes de rectificación» exige riesgo.confirmar_rectificacion', () => {
    const entry = (capabilities: Parameters<typeof visibleSections>[0]) =>
      visibleSections(capabilities)
        .flatMap((section) => section.items)
        .some((item) => item.label === 'Solicitudes de rectificación')

    expect(entry(capabilitiesOf('Docente'))).toBe(true)
    expect(entry(capabilitiesOf('Invitado'))).toBe(true)
    expect(entry(capabilitiesOf('Administrador'))).toBe(false)
    expect(entry(capabilitiesOf('Auxiliar'))).toBe(false)
    expect(entry(['examenes.gestionar'])).toBe(false)
  })

  it('una sección sin ninguna entrada permitida no se devuelve', () => {
    // Con la capacidad de entrada pero sin las de sus entradas, la sección queda vacía y se omite.
    const sections = visibleSections(['administracion.gestionar'])

    expect(sections.map((section) => section.label)).toEqual([
      'Cuentas y roles',
      'Catálogo académico y ambientes',
      'Historial, auditoría y reportes'
    ])
  })

  it('«Rectificar registro de la central» exige riesgo.rectificar, no solo la capacidad de administración', () => {
    const rectify = (capabilities: Parameters<typeof visibleSections>[0]) =>
      visibleSections(capabilities)
        .flatMap((section) => section.items)
        .some((item) => item.label === 'Rectificar registro de la central')

    expect(rectify(['administracion.gestionar', 'riesgo.consultar'])).toBe(false)
    expect(rectify(['administracion.gestionar', 'riesgo.rectificar'])).toBe(true)
    expect(rectify(capabilitiesOf('Docente'))).toBe(false)
  })

  it('el Docente no ve secciones del Auxiliar, ni el Auxiliar las del Docente', () => {
    const teacher = menuOf('Docente').map((section) => section.label)
    const assistant = menuOf('Auxiliar').map((section) => section.label)

    expect(teacher).not.toContain('Exámenes y grupos')
    expect(teacher).not.toContain('Control de ingreso y reportes')
    expect(assistant).not.toContain('Control de ingreso y examen en curso')
    expect(assistant).not.toContain('Central de riesgo')
  })

  it('el Administrador no ve secciones del Docente aunque comparta la Central de riesgo', () => {
    const admin = visibleSections(capabilitiesOf('Administrador'))
    const riskSections = admin.filter((section) => section.label === 'Central de riesgo')

    expect(riskSections).toHaveLength(1)
    expect(riskSections[0].items.map((item) => item.label)).toEqual([
      'Consultar central',
      'Rectificar registro de la central'
    ])
  })

  it('«Registrar estudiante con beneficio» lo ven Docente, Invitado, Auxiliar y Auxiliar temporal, no el Administrador', () => {
    for (const role of ['Docente', 'Invitado', 'Auxiliar', 'Auxiliar temporal'] as const) {
      const items = menuOf(role).flatMap((section) => section.items)

      expect(items).toContainEqual(['Registrar estudiante con beneficio', '/estudiante-beneficio'])
    }

    const adminEntries = menuOf('Administrador').flatMap((section) =>
      section.items.map(([label]) => label)
    )

    expect(adminEntries).not.toContain('Registrar estudiante con beneficio')
  })

  it('«Registrar situación excepcional» ya no existe en ningún menú ni ruta', () => {
    const entries = NAVIGATION.flatMap((section) => section.items)

    expect(entries.some((item) => item.label === 'Registrar situación excepcional')).toBe(false)
    expect(entries.some((item) => item.to === '/situacion-excepcional')).toBe(false)
  })

  it('«Registrar estudiante excepcional» es solo del Docente, con la capacidad de casos especiales', () => {
    const entries = NAVIGATION.flatMap((section) => section.items).filter(
      (item) => item.label === 'Registrar estudiante excepcional'
    )

    expect(entries.map((item) => [item.to, item.capability])).toEqual([
      ['/estudiante-excepcional', 'casos-especiales.gestionar']
    ])
    const inEntryControl = menuOf('Docente').find(
      (section) => section.label === 'Control de ingreso y examen en curso'
    )

    expect(inEntryControl?.items).toContainEqual([
      'Registrar estudiante excepcional',
      '/estudiante-excepcional'
    ])

    for (const role of ['Invitado', 'Auxiliar', 'Auxiliar temporal', 'Administrador'] as const) {
      const labels = menuOf(role).flatMap((section) => section.items.map(([label]) => label))

      expect(labels).not.toContain('Registrar estudiante excepcional')
    }
  })

  it('la entrada de beneficios no depende de un examen: solo de la capacidad', () => {
    const items = NAVIGATION.flatMap((section) => section.items).filter(
      (item) => item.to === '/estudiante-beneficio'
    )

    expect(items.map((item) => item.capability)).toEqual([
      'beneficios.registrar',
      'beneficios.registrar'
    ])
  })

  it('«Reportar incidencia» es visible para Docente, Invitado y Auxiliar, no para el Administrador', () => {
    for (const role of ['Docente', 'Invitado', 'Auxiliar'] as const) {
      const items = menuOf(role).flatMap((section) => section.items)

      expect(items).toContainEqual(['Reportar incidencia', '/reportar-incidencia'])
    }

    const adminEntries = menuOf('Administrador').flatMap((section) =>
      section.items.map(([label]) => label)
    )

    expect(adminEntries).not.toContain('Reportar incidencia')
  })

  it('«Reportar incidencia» no depende de un examen: solo de incidencias.registrar', () => {
    const items = NAVIGATION.flatMap((section) => section.items).filter(
      (item) => item.to === '/reportar-incidencia'
    )

    expect(items.map((item) => item.capability)).toEqual([
      'incidencias.registrar',
      'incidencias.registrar'
    ])
  })

  it.each(['Docente', 'Invitado', 'Auxiliar'] as const)(
    '%s con incidencias.registrar pero sin beneficios.registrar sigue viendo «Reportar incidencia»',
    (role) => {
      const capabilities = capabilitiesOf(role).filter(
        (capability) => capability !== 'beneficios.registrar'
      )
      const items = visibleSections(capabilities).flatMap((section) =>
        section.items.map((item) => item.label)
      )

      expect(capabilities).toContain('incidencias.registrar')
      expect(items).toContain('Reportar incidencia')
      expect(items).not.toContain('Registrar estudiante con beneficio')
    }
  )

  it('«Bitácora» es visible solo para el Administrador (CA-11)', () => {
    expect(menuOf('Administrador').flatMap((section) => section.items)).toContainEqual([
      'Bitácora',
      '/bitacora'
    ])

    for (const role of ['Docente', 'Invitado', 'Auxiliar'] as const) {
      const labels = menuOf(role).flatMap((section) => section.items.map(([label]) => label))

      expect(labels).not.toContain('Bitácora')
    }
  })

  it('«Bitácora» exige bitacora.consultar y no la capacidad genérica de administración', () => {
    const items = NAVIGATION.flatMap((section) => section.items).filter(
      (item) => item.to === '/bitacora'
    )

    expect(items.map((item) => item.capability)).toEqual(['bitacora.consultar'])
  })

  it('el reporte de bitacora exige la capacidad especifica', () => {
    const items = NAVIGATION.flatMap((section) => section.items).filter(
      (item) => item.to === '/reportes/bitacora'
    )

    expect(items.map((item) => item.capability)).toEqual(['bitacora.consultar'])
  })

  it('la capacidad generica de administracion no concede el reporte de bitacora', () => {
    const items = visibleSections(['administracion.gestionar']).flatMap((section) => section.items)

    expect(items.some((item) => item.to === '/reportes/bitacora')).toBe(false)
  })

  it('el administrador con permiso de bitacora puede ver el reporte', () => {
    const items = visibleSections(['administracion.gestionar', 'bitacora.consultar']).flatMap(
      (section) => section.items
    )

    expect(items.some((item) => item.to === '/reportes/bitacora')).toBe(true)
  })

  it('retirar el permiso de bitacora oculta el reporte al administrador', () => {
    const capabilities = capabilitiesOf('Administrador').filter(
      (capability) => capability !== 'bitacora.consultar'
    )

    const items = visibleSections(capabilities).flatMap((section) => section.items)

    expect(items.some((item) => item.to === '/reportes/bitacora')).toBe(false)
    expect(items.some((item) => item.to === '/reportes/incidencias')).toBe(true)
  })

  it.each(['Docente', 'Invitado', 'Auxiliar', 'Auxiliar temporal'] as const)(
    '%s tiene una sola entrada «Control del examen» y ninguna de las que reunió', (role) => {
      const items = menuOf(role).flatMap((section) => section.items)

      expect(items.filter(([label]) => label === 'Control del examen')).toEqual([['Control del examen', '/examenes/control']])
      expect(items.map(([label]) => label)).not.toEqual(expect.arrayContaining(['En curso']))
      expect(items.map(([, to]) => to).join()).not.toMatch(/en-curso|terminar|controlar-tiempo/)
    })
})
