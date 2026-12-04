import type { ResourceResponse } from '@/types/api.types'
import type { Classroom, Exam, ExamStatus, Group } from './exams.types'

export const ATTENDANCE_STATUSES = ['PENDIENTE', 'A_TIEMPO', 'CON_RETRASO', 'AUSENTE', 'NO_APLICA'] as const
export const ATTENDANCE_ELIGIBILITIES = ['HABILITADO', 'NO_HABILITADO', 'CASO_ESPECIAL'] as const
export const ATTENDANCE_STUDENT_TYPES = ['regular', 'excepcional'] as const
export const ATTENDANCE_UNASSIGNED_ROOM = 'sin_asignar'

export type AttendanceStatus = typeof ATTENDANCE_STATUSES[number]
export type AttendanceEligibility = typeof ATTENDANCE_ELIGIBILITIES[number]
export type AttendanceStudentType = typeof ATTENDANCE_STUDENT_TYPES[number]
export type AttendanceRoomOrigin = 'real' | 'excepcional' | 'planificado' | 'disponible'
export type AttendanceCareer = { id_carrera: number; nombre: string }
export type AttendanceGroup = Pick<Group, 'id_grupo' | 'num_grupo'>
export type AttendanceTeacherGroup = AttendanceGroup & { docente: string | null }

interface ExamAttendanceContext extends Pick<Exam, 'id_examen' | 'nombre_examen'> {
  estado: Extract<ExamStatus, 'PROGRAMADO' | 'EN_CURSO' | 'FINALIZADO'>
  ingreso_abierto_en: string | null
  grupos: AttendanceGroup[]
}

export interface ExamAttendanceExam extends ExamAttendanceContext, Pick<Exam, 'fecha' | 'hora_inicio'> {
  hora_fin: string | null
  materia: NonNullable<Exam['materia']> | null
  ambientes: Pick<Classroom, 'id_ambiente' | 'nro_aula'>[]
}

export interface ExamAttendanceStudent {
  id_estudiante: number
  cod_sis: string
  nombre_completo: string
  carrera: AttendanceCareer | null
  grupo: AttendanceGroup
  id_ambiente: number | null
  ambiente: string | null
  origen_ambiente: AttendanceRoomOrigin | null
  estado_habilitacion: AttendanceEligibility
  estado_ingreso: AttendanceStatus
  hora_ingreso: string | null
  es_excepcional: boolean
  expulsado_en: string | null
}

export interface ExamAttendanceDetail extends ExamAttendanceContext {
  id_ambiente_asignado: number | null
  /** HU-027: con «lista por grupo» las filas vienen ordenadas por grupo. */
  lista_por_grupo: boolean
  grupos: AttendanceTeacherGroup[]
  estudiantes: ExamAttendanceStudent[]
}

export interface ExamAttendanceMeta {
  current_page: number
  last_page: number
  per_page: number
  /** Coincidencias tras aplicar los filtros. */
  total: number
  estadisticas: {
    total: number
    habilitados: number
    no_habilitados: number
    a_tiempo: number
    con_retraso: number
    pendientes: number
    ausentes: number
    expulsados: number
  }
  filtros: {
    carreras: AttendanceCareer[]
    ambientes: { id_ambiente: number | null; nro_aula: string }[]
    habilitaciones: AttendanceEligibility[]
    estados_ingreso: AttendanceStatus[]
  }
}

export interface ExamAttendanceSummary {
  id_examen: number
  estado: ExamAttendanceDetail['estado']
  /** Aula del auxiliar; null cuando se ven todos los ambientes. */
  ambiente_asignado: string | null
  estadisticas: ExamAttendanceMeta['estadisticas']
  incidencias_pendientes: number
}

export type ExamAttendanceDetailResponse = ResourceResponse<ExamAttendanceDetail, ExamAttendanceMeta>

export interface ExamAttendanceFilters {
  q?: string
  carrera?: number
  ambiente?: number | typeof ATTENDANCE_UNASSIGNED_ROOM
  habilitacion?: AttendanceEligibility
  estado_ingreso?: AttendanceStatus
  tipo_estudiante?: AttendanceStudentType
  expulsados?: '1'
  page?: number
}
