/** Estado de una incidencia: el de revisión de su reporte (HU-045) o «no reportado» para un intento ajeno. */
export type IncidentState = 'APROBADO' | 'PENDIENTE' | 'RECHAZADO' | 'NO_REPORTADO'

/** Tipo elegido en el filtro: id del catálogo tipo_falta o «AJENO» (intentos a exámenes ajenos sin reporte). */
export type IncidentTypeFilter = number | 'AJENO'

/** Una incidencia del reporte (IncidentsReportResource). */
export interface IncidentRecord {
  origen: 'REPORTE' | 'INTENTO'
  id: number
  /** dd/mm/aaaa hh:mm en hora de La Paz. */
  fecha: string
  cod_sis: string
  estudiante: string
  carrera: string | null
  examen: string
  tipo: string
  estado: IncidentState
  estado_etiqueta: string
}

/** Filtros del reporte; viven en la URL (`?desde=&hasta=&facultad=&carrera=&tipo=&estado=&page=`). */
export interface IncidentsReportFilters {
  desde: string
  hasta: string
  facultad: number | null
  carrera: number | null
  tipo: IncidentTypeFilter | null
  estado: IncidentState | null
  page: number
}

/** Totales del reporte (meta del backend). */
export interface IncidentsReportStats {
  total: number
  estudiantes: number
  aprobadas: number
  pendientes: number
  noReportadas: number
}

/** Página del reporte ya normalizada para la vista. */
export interface IncidentsReportPage {
  items: IncidentRecord[]
  stats: IncidentsReportStats
  page: number
  perPage: number
  total: number
  totalPages: number
}

/** Respuesta cruda de GET /api/reportes/incidencias. */
export interface IncidentsReportListResponse {
  data: IncidentRecord[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    from: number | null
    to: number | null
    total: number
    total_estudiantes: number
    total_aprobadas: number
    total_pendientes: number
    total_rechazadas: number
    total_no_reportadas: number
  }
}

/** Facultad activa del catálogo, para el filtro. */
export interface Faculty {
  id_facultad: number
  nombre: string
  codigo: string
}

/** Carrera activa; el filtro solo muestra las de la facultad elegida. */
export interface Career {
  id_carrera: number
  nombre: string
  codigo: string
  id_facultad: number
}

/** Tipo de falta del catálogo (GET /api/tipos-falta). */
export interface FaultType {
  id_falta: number
  nombre: string
  descripcion: string | null
}
