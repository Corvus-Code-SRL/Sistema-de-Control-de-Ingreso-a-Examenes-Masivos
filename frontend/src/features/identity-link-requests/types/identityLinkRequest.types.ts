/** Solicitar registro previo (HU-070). Contrato en docs/api/solicitar-registro-previo.md. */

export type StudentLinkState =
  | 'REGISTRADO'
  | 'ENLACE_VIGENTE'
  | 'EN_COLA'
  | 'PENDIENTE'
  | 'ERROR_ENVIO'
  | 'REQUIERE_REVISION'

export interface GroupOption {
  id_grupo: number
  label: string
  num_grupo: string
}

export interface RosterStudentLink {
  id_estudiante: number
  cod_sis: string
  nombre_completo: string
  correo_destino: string
  estado: StudentLinkState
  registrado_en: string | null
  fecha_envio: string | null
  vence_en: string | null
  enlace_vencido: boolean
  solicitado_por_otro: boolean
}

export interface RosterLinkTotals extends Record<StudentLinkState, number> {
  nomina: number
  a_enviar: number
  a_reintentar: number
}

export interface RosterLinkSummary {
  id_grupo: number
  periodo: string | null
  vigencia_dias: number
  totales: RosterLinkTotals
  estudiantes: RosterStudentLink[]
}

export interface RequestLinksResult {
  encolados: number
  reintentos: number
  omitidos_registrados: number
  omitidos_vigentes: number
  ya_en_cola: number
}

export type StateFilter = 'TODOS' | StudentLinkState
