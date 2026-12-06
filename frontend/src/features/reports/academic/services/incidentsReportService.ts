import { apiClient } from '@/lib/api-client'
import type {
  IncidentsReportFilters,
  IncidentsReportListResponse,
  IncidentsReportPage,
} from '../types/incidentsReport.types'

export const INCIDENTS_REPORT_PER_PAGE = 10

/** Un reporte grande tarda en armarse en el servidor: el archivo espera más que una consulta normal. */
const FILE_TIMEOUT_MS = 120_000

type FileFilters = Omit<IncidentsReportFilters, 'page'>

/** Filtros tal como los espera el backend: los vacíos no se mandan. */
function queryOf({ desde, hasta, facultad, carrera, tipo, estado }: FileFilters) {
  return {
    desde,
    hasta,
    facultad: facultad ?? undefined,
    carrera: carrera ?? undefined,
    tipo: tipo ?? undefined,
    estado: estado ?? undefined,
  }
}

/** Página del reporte: incidencias ordenadas por tipo y fecha, con los totales del rango. */
export async function getIncidentsReport(
  filters: IncidentsReportFilters,
  signal?: AbortSignal
): Promise<IncidentsReportPage> {
  const response = await apiClient<IncidentsReportListResponse>('/reportes/incidencias', {
    query: { ...queryOf(filters), page: filters.page, per_page: INCIDENTS_REPORT_PER_PAGE },
    signal,
  })

  return {
    items: response.data,
    stats: {
      total: response.meta.total,
      estudiantes: response.meta.total_estudiantes,
      aprobadas: response.meta.total_aprobadas,
      pendientes: response.meta.total_pendientes,
      noReportadas: response.meta.total_no_reportadas,
    },
    page: response.meta.current_page,
    perPage: response.meta.per_page,
    total: response.meta.total,
    totalPages: Math.max(1, response.meta.last_page),
  }
}

/** El PDF y el Excel se piden como archivo con los mismos filtros, sin página. */
export function getIncidentsReportFile(
  format: 'pdf' | 'excel',
  filters: FileFilters,
  signal?: AbortSignal
): Promise<Blob> {
  return apiClient<Blob>(`/reportes/incidencias/${format}`, {
    query: queryOf(filters),
    responseType: 'blob',
    timeoutMs: FILE_TIMEOUT_MS,
    signal,
  })
}
