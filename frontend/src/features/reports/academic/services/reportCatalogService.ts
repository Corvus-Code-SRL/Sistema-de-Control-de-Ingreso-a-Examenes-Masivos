import { apiClient } from '@/lib/api-client'
import type { Career, FaultType } from '../types/incidentsReport.types'

/** Carreras activas; el filtro las reduce a las de la facultad elegida. */
export async function getCareers(signal?: AbortSignal): Promise<Career[]> {
  const response = await apiClient<{ data: Career[] }>('/administracion/carreras', { signal })

  return response.data
}

/** Catálogo de tipos de falta para el filtro «Tipo». */
export async function getFaultTypes(signal?: AbortSignal): Promise<FaultType[]> {
  const response = await apiClient<{ data: FaultType[] }>('/tipos-falta', { signal })

  return response.data
}
