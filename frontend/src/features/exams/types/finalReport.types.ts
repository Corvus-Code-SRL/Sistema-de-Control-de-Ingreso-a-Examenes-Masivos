/** Respuesta de GET /api/examenes/{exam}/reporte-final (HU-051). */

export interface FinalReportHeader {
  id_examen: number
  nombre_examen: string
  materia: string | null
  docente: string | null
  fecha: string
  hora_inicio: string | null
  hora_fin: string | null
  generado_en: string
}

export interface FinalReportAttendance {
  inscritos: number
  a_tiempo: number
  con_retraso: number
  ausentes: number
  no_habilitados: number
  sin_clasificar: number
}

export interface FinalReportGroup extends FinalReportAttendance {
  id_grupo: number
  num_grupo: string
}

export interface FinalReportStudent {
  cod_sis: string
  nombre: string
  /** Agregado solo a la lista de este examen (HU-023), con el motivo del registro. */
  es_excepcional?: boolean
  motivo_excepcional?: string | null
  ambiente: string | null
  hora_ingreso: string | null
  estado: string
}

export interface FinalReportIncident {
  hora: string
  estudiante: string | null
  tipo: string | null
  decision: string
  observacion: string | null
}

/** Estudiante al que se le registró un beneficio durante el examen (HU-057). */
export interface FinalReportBenefit {
  hora: string
  cod_sis: string
  estudiante: string
  registrado_por: string | null
}

export interface FinalReport {
  cabecera: FinalReportHeader
  asistencia: {
    grupos: FinalReportGroup[]
    totales: FinalReportAttendance
  }
  estudiantes: FinalReportStudent[]
  incidencias: FinalReportIncident[]
  beneficios: FinalReportBenefit[]
}
