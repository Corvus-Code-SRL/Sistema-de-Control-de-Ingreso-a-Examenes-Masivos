import { apiClient } from '@/lib/api-client'
import type { Faculty } from '../types/incidentsReport.types'

/** Catálogo de facultades activas para el filtro del reporte. */
export async function getFaculties(signal?: AbortSignal): Promise<Faculty[]> {
  const response = await apiClient<{ data: Faculty[] }>('/facultades', { signal })

  return response.data
}
