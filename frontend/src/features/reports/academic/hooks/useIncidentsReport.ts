import { useCallback } from 'react'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { getIncidentsReport } from '../services/incidentsReportService'
import type { IncidentsReportFilters, IncidentsReportPage } from '../types/incidentsReport.types'

/**
 * Página del reporte. Mientras llega la nueva página, `page` conserva la anterior y `isStale` lo indica para que
 * la vista atenúe la tabla sin desmontarla.
 */
export function useIncidentsReport(filters: IncidentsReportFilters) {
  const { desde, hasta, facultad, carrera, tipo, estado, page: pageNumber } = filters
  const resource = useAsyncResource<IncidentsReportPage>(
    useCallback(
      (signal) => getIncidentsReport({ desde, hasta, facultad, carrera, tipo, estado, page: pageNumber }, signal),
      [desde, hasta, facultad, carrera, tipo, estado, pageNumber]
    ),
    [desde, hasta, facultad, carrera, tipo, estado, pageNumber]
  )

  return {
    page: resource.data,
    isStale: resource.status === 'loading' && resource.data !== null,
    status: resource.status,
    error: resource.error,
    reload: resource.reload,
  }
}
