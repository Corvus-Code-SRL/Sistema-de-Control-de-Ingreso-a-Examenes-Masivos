import type { Area, RoleName } from './types/auth.types'

/**
 * Capacidades de la interfaz: lo que un rol permite hacer en pantalla.
 *
 * Las rutas y el menú piden una capacidad, nunca un nombre de rol. Las capacidades del Docente, del
 * Invitado y de la Central de Riesgo salen de `ACCESS_BY_FEATURE`, que es el espejo de
 * `config('sciem.access')` del backend (backend/config/sciem.php). Ambos mapas DEBEN mantenerse
 * iguales: capabilities.access.test.ts falla si difieren. Cambiar el acceso de un rol es editar su
 * lista en los dos lugares.
 *
 * El Auxiliar y el Administrador conservan además sus capacidades propias (`ROLE_OWN_CAPABILITIES`).
 * El Auxiliar es una versión liviana del Docente: sus capacidades operativas (ingreso e incidencias)
 * las comparten los roles que ejercen la docencia. Las propias de la auxiliatura
 * (`asignaciones.consultar`) quedan fuera de esa herencia.
 *
 * El Auxiliar temporal (HU-067) opera la puerta de su examen (`ingreso.operar`, `ingreso.puerta`) y reporta
 * incidencias (`incidencias.registrar`) como un Auxiliar, siempre dentro de su examen y su ambiente.
 * Puede consultar el seguimiento de ingreso mediante el permiso independiente de HU-066.
 * Crearlo es una función del Docente y del Invitado (`temporary_assistants`).
 *
 * Esto NO decide si un docente puede actuar sobre UN examen concreto (ser su dueño, estar
 * habilitado como auxiliar o haber aceptado una invitación): esa es una política del backend.
 */

/** Funciones con acceso configurable por rol; los mismos nombres que `sciem.access` del backend. */
export type AccessFeature =
  | 'teaching'
  | 'exam_assistants'
  | 'incidents'
  | 'risk_center'
  | 'group_assistants'
  | 'report_assistant'
  | 'special_cases'
  | 'invite_teachers'
  | 'audit_log'
  | 'risk_rectify'
  | 'risk_rectify_confirm'
  | 'exam_timer'
  | 'eligible_list'
  | 'room_distribution'
  | 'temporary_assistants'
  | 'exam_attendance'
  | 'exam_extension'
  | 'exam_schedule'
  | 'assistant_schedule'
  | 'assistant_groups'

/**
 * Qué roles ejercen cada función. El Invitado (docente sin código SIS) ejerce la docencia, habilita
 * auxiliares por examen y revisa incidencias; no consulta la Central de Riesgo, no gestiona
 * auxiliares de grupo, no reporta auxiliares, no acepta casos especiales y, hasta que producto lo
 * decida, no invita a otros docentes. La bitácora (`audit_log`) y la rectificación de registros de la
 * Central de Riesgo (`risk_rectify`) son solo del Administrador: consultar la Central no la concede.
 * El seguimiento de ingreso (`exam_attendance`) lo consulta el Invitado con el mismo alcance que el Docente.
 * Confirmar o rechazar una solicitud de rectificación (`risk_rectify_confirm`) es del Docente y del Invitado,
 * que pueden ser quien aprobó el reporte, aunque no consulten la Central.
 */
export const ACCESS_BY_FEATURE: Record<AccessFeature, readonly RoleName[]> = {
  teaching: ['Docente', 'Invitado'],
  exam_assistants: ['Docente', 'Invitado'],
  incidents: ['Docente', 'Invitado'],
  risk_center: ['Administrador', 'Docente'],
  group_assistants: ['Docente'],
  report_assistant: ['Docente'],
  special_cases: ['Docente'],
  invite_teachers: ['Docente'],
  audit_log: ['Administrador'],
  risk_rectify: ['Administrador'],
  risk_rectify_confirm: ['Docente', 'Invitado'],
  exam_timer: ['Docente', 'Invitado'],
  eligible_list: ['Docente', 'Invitado'],
  room_distribution: ['Docente', 'Invitado'],
  temporary_assistants: ['Docente', 'Invitado'],
  exam_attendance: ['Docente', 'Invitado', 'Auxiliar', 'Auxiliar temporal'],
  exam_extension: ['Docente', 'Invitado'],
  exam_schedule: ['Docente', 'Invitado'],
  assistant_schedule: ['Auxiliar', 'Auxiliar temporal'],
  assistant_groups: ['Auxiliar'],
}

export const CAPABILITIES_BY_FEATURE = {
  teaching: [
    'grupos.gestionar',
    'examenes.gestionar',
    'ingreso.operar',
    'incidencias.registrar',
    'beneficios.registrar',
  ],
  exam_assistants: ['auxiliares.examen'],
  incidents: ['incidencias.revisar'],
  risk_center: ['riesgo.consultar'],
  group_assistants: ['auxiliares.gestionar'],
  report_assistant: ['auxiliares.reportar'],
  special_cases: ['casos-especiales.gestionar'],
  invite_teachers: ['docentes.invitar'],
  audit_log: ['bitacora.consultar'],
  risk_rectify: ['riesgo.rectificar'],
  risk_rectify_confirm: ['riesgo.confirmar_rectificacion'],
  exam_timer: ['examenes.controlar-tiempo'],
  eligible_list: ['examenes.cargar-habilitados'],
  room_distribution: ['examenes.distribuir-habilitados'],
  temporary_assistants: ['auxiliares.temporales'],
  exam_attendance: ['examenes.consultar-seguimiento-ingreso'],
  exam_extension: ['examenes.ampliar-horario'],
  exam_schedule: ['examenes.consultar-horario'],
  assistant_schedule: ['asignaciones.horario'],
  // «Mis grupos» de solo lectura: su pantalla es `asignaciones.consultar`, capacidad propia del Auxiliar.
  assistant_groups: [],
} as const

export const ROLE_OWN_CAPABILITIES = {
  Auxiliar: [
    'ingreso.operar',
    'incidencias.registrar',
    'beneficios.registrar',
    'asignaciones.consultar',
    'ingreso.puerta',
  ],
  'Auxiliar temporal': ['ingreso.operar', 'incidencias.registrar', 'beneficios.registrar', 'ingreso.puerta'],
  Administrador: ['administracion.gestionar'],
  Docente: [],
  Invitado: [],
} as const

export type Capability =
  | (typeof CAPABILITIES_BY_FEATURE)[AccessFeature][number]
  | (typeof ROLE_OWN_CAPABILITIES)[RoleName][number]

const ROLE_NAMES = Object.keys(ROLE_OWN_CAPABILITIES) as RoleName[]

function buildCapabilities(role: RoleName): readonly Capability[] {
  const fromFeatures = (Object.keys(ACCESS_BY_FEATURE) as AccessFeature[])
    .filter((feature) => ACCESS_BY_FEATURE[feature].includes(role))
    .flatMap((feature) => CAPABILITIES_BY_FEATURE[feature])

  return [...new Set<Capability>([...ROLE_OWN_CAPABILITIES[role], ...fromFeatures])]
}

const CAPABILITIES_BY_ROLE: Record<RoleName, readonly Capability[]> = {
  Administrador: buildCapabilities('Administrador'),
  Docente: buildCapabilities('Docente'),
  Auxiliar: buildCapabilities('Auxiliar'),
  Invitado: buildCapabilities('Invitado'),
  'Auxiliar temporal': buildCapabilities('Auxiliar temporal'),
}

function isRoleName(name: string): name is RoleName {
  return ROLE_NAMES.includes(name as RoleName)
}

/** Un rol desconocido no concede nada. */
export function capabilitiesOf(roleName: string | null | undefined): readonly Capability[] {
  return roleName && isRoleName(roleName) ? CAPABILITIES_BY_ROLE[roleName] : []
}

export function hasCapability(roleName: string | null | undefined, capability: Capability): boolean {
  return capabilitiesOf(roleName).includes(capability)
}

/** El área de trabajo (navegación y rutas) que corresponde a un rol. */
export function areaForRole(roleName: string | null | undefined): Area {
  if (roleName === 'Administrador') return 'administrador'
  if (roleName === 'Auxiliar' || roleName === 'Auxiliar temporal') return 'auxiliar'

  return 'docente'
}
