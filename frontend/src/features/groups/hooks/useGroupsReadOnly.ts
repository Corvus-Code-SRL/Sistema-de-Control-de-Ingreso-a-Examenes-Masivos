import { useCurrentUser } from '@/features/auth'

/**
 * «Mis grupos» y el detalle del grupo se abren en solo lectura cuando la cuenta consulta grupos sin
 * gestionarlos (`asignaciones.consultar` sin `grupos.gestionar`: el Auxiliar fijo). Se decide por la
 * capacidad, nunca por el nombre del rol; sin sesión se conserva la vista completa del docente.
 */
export function useGroupsReadOnly(): boolean {
  const { capabilities } = useCurrentUser()

  return capabilities.includes('asignaciones.consultar') && !capabilities.includes('grupos.gestionar')
}
