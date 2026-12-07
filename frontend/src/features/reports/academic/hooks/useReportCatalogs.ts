import { useCallback } from 'react'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { getFaculties } from '../services/facultiesService'
import { getCareers, getFaultTypes } from '../services/reportCatalogService'
import type { Career, Faculty, FaultType } from '../types/incidentsReport.types'

/** Catálogos de los filtros. Si uno falla, solo ese filtro se deshabilita: el reporte sigue. */
export function useReportCatalogs() {
  const faculties = useAsyncResource<Faculty[]>(
    useCallback((signal) => getFaculties(signal), []),
    []
  )
  const careers = useAsyncResource<Career[]>(
    useCallback((signal) => getCareers(signal), []),
    []
  )
  const types = useAsyncResource<FaultType[]>(
    useCallback((signal) => getFaultTypes(signal), []),
    []
  )

  return {
    faculties: faculties.data ?? [],
    careers: careers.data ?? [],
    types: types.data ?? [],
    facultiesUnavailable: faculties.status === 'error',
    careersUnavailable: careers.status === 'error',
    typesUnavailable: types.status === 'error',
  }
}
