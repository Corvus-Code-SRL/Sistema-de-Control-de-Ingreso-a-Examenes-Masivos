import { apiClient, apiPost } from '@/lib/api-client'
import type { GroupOption, RequestLinksResult, RosterLinkSummary } from '../types/identityLinkRequest.types'

/** Grupos activos del docente en el período vigente. */
export async function listRequestGroups(signal?: AbortSignal): Promise<GroupOption[]> {
  const response = await apiClient<{ data: GroupOption[] }>('/registro-previo/grupos', { signal })

  return response.data
}

/** Resumen de la nómina: estados y correo de destino, sin CI, fotos ni enlaces. 403 si no es suya. */
export async function getRosterLinkSummary(groupId: number, signal?: AbortSignal): Promise<RosterLinkSummary> {
  const response = await apiClient<{ data: RosterLinkSummary }>(`/grupos/${groupId}/registro-identidad`, { signal })

  return response.data
}

/** Deja los enlaces en cola; los correos salen por lotes desde el servidor. 422 si no hay pendientes. */
export async function requestRosterLinks(groupId: number): Promise<RequestLinksResult> {
  const response = await apiPost<{ data: RequestLinksResult }>(`/grupos/${groupId}/registro-identidad/enlaces`, {})

  return response.data
}
