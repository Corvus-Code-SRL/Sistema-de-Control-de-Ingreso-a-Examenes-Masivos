// Exámenes en curso y estudiantes presentes que comparten «Reportar incidencia» y «Registrar estudiante con beneficio».
export interface WorkspaceRoom {
  id_ambiente: number
  nro_aula: string
}

export interface WorkspacePageMeta {
  current_page: number
  last_page: number
  total: number
}

export interface WorkspaceExam {
  id_examen: number
  nombre_examen: string
  fecha: string
  estado: 'EN_CURSO'
}

export interface WorkspaceExamsPage {
  data: WorkspaceExam[]
  meta: WorkspacePageMeta
}

export interface WorkspaceStudent {
  id_estudiante: number
  cod_sis: string
  nombre_completo: string
  estado_ingreso: 'INGRESO' | 'CON_RETRASO'
  ambiente: WorkspaceRoom
  /** Solo en el contexto de incidencias: las reportadas durante el examen. */
  total_incidencias?: number
  /** Solo en el contexto de beneficios: nulo mientras no tenga uno. */
  beneficio?: { registrado_en: string; otorgante: string } | null
}

export interface ExamWorkspace {
  examen: WorkspaceExam
  ambiente_control: number | null
  ambientes: WorkspaceRoom[]
  hora_servidor: string
  estudiantes: WorkspaceStudent[]
  paginacion: WorkspacePageMeta
}

export interface WorkspaceFilters {
  page?: number
  id_ambiente?: number
  id_estudiante?: number
  q?: string
}

/** Hora del día en Bolivia, la zona de la sede; una fecha inválida no se muestra como «Invalid Date». */
export function formatWorkspaceTime(value: string): string {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return 'Hora no disponible'
  return new Intl.DateTimeFormat('es-BO', {
    timeZone: 'America/La_Paz', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).format(date)
}
