/* =========================================================================
 * HU-045 — Revisar incidencias con doble comprobación
 * ========================================================================= */

export type IncidentSource = 'estudiante'
export type IncidentState = 'PENDIENTE' | 'APROBADO' | 'RECHAZADO'
export type IncidentFilter = 'pendiente' | 'revisada'

export interface IncidentPerson {
  nombre_completo: string
  codigo: string
  grupo: string | null
  carrera: string | null
  foto_url: string | null
}

export interface IncidentExam {
  id_examen: number
  nombre_examen: string
  fecha: string
  materia: string | null
}

export interface IncidentTypeFault {
  id: number
  nombre: string
}

export interface IncidentReporter {
  nombre_completo: string
  rol: string
}

export interface IncidentReviewer {
  nombre_completo: string
  fecha_revision: string
  observacion_revision: string | null
}

export interface IncidentClassroom {
  id_ambiente: number
  nro_aula: string
}

export interface IncidentAttempt {
  id_intento: number
  motivo: string
  motivo_legible: string
  observacion: string | null
  fecha_intento: string
  hora_intento: string
  ambiente: IncidentClassroom | null
}

export interface IncidentEvidence {
  nombre: string
  tipo: string
  tamano_bytes: number | null
  disponible: boolean
  url: string
  orden?: number
}

/** DTO completo de una incidencia en la vista de revisión (HU-045). */
export interface IncidentReview {
  id: string
  origen?: 'LEGADO' | 'CONTROL_INGRESO' | 'EN_CURSO'
  retiro_examen?: boolean
  tipo: IncidentSource
  estado: IncidentState
  persona: IncidentPerson
  examen: IncidentExam
  tipo_falta: IncidentTypeFault
  descripcion: string | null
  evidencia_url: string | null
  evidencia: IncidentEvidence | null
  /** Todos los archivos, en orden; `evidencia` es el primero. */
  evidencias?: IncidentEvidence[]
  reportante: IncidentReporter
  fecha_reporte: string
  hora_reporte: string
  ambiente: IncidentClassroom | null
  intento: IncidentAttempt | null
  revisor: IncidentReviewer | null
  en_central_riesgo: boolean
  /** Se aprobó y un administrador lo retiró de la Central (HU-062): ya no cuenta como antecedente. */
  retirado_de_central_riesgo: boolean
}

export interface IncidentListResponse {
  data: IncidentReview[]
  /** Puede faltar ante una respuesta inesperada: quien la lee debe tolerarlo. */
  meta?: {
    total_pendientes: number
    total_revisadas: number
  }
}

export interface IncidentDetailResponse {
  data: IncidentReview
}
/** Momento del reporte: la API solo ofrece (y acepta) los tipos de falta de ese contexto. */
export const FAULT_CONTEXT = {
  ENTRY: 'INGRESO',
  IN_PROGRESS: 'EN_CURSO',
} as const

export type FaultContext = typeof FAULT_CONTEXT[keyof typeof FAULT_CONTEXT]

export interface IncidentType {
  id_falta: number
  nombre: string
  descripcion: string | null
}

/** Flujo que originó el intento rechazado: decide la ruta del reporte y los avisos de error. */
export const REPORT_INCIDENT_FLOW = {
  ENTRY_CONTROL: 'ENTRY_CONTROL',
  LATE_ENTRY: 'LATE_ENTRY',
} as const

export type ReportIncidentFlow = typeof REPORT_INCIDENT_FLOW[keyof typeof REPORT_INCIDENT_FLOW]

export interface ReportIncidentContext {
  /** Sin indicar, el control de ingreso (HU-032); LATE_ENTRY para el ingreso con retraso (HU-037). */
  flow?: ReportIncidentFlow
  examId: number
  examName: string
  roomId: number
  attemptId: number
  student: { id_estudiante: number; cod_sis: string; nombre_completo: string }
  roomName: string
  reason: string
  timeLabel?: string
}

export interface ExamIncidentContext extends Omit<ReportIncidentContext, 'attemptId' | 'reason' | 'flow'> {
  origin: 'EN_CURSO'
}

export type IncidentDialogContext = ReportIncidentContext | ExamIncidentContext

export interface IncidentReportInput {
  incidentTypeId: string
  description: string
  evidence: File[]
  retire?: boolean
}

export interface IncidentReport {
  id_reporte_est: number
  id_intento: number | null
  estado: 'PENDIENTE'
}

export type IncidentFormErrors = Partial<Record<'id_tipo_falta' | 'descripcion' | 'evidencia', string>>
