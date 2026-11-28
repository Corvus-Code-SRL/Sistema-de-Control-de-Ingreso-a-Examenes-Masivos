import { apiPost } from '@/lib/api-client'
import type {
  IdentityLinkInfo,
  IdentityLinkResponse,
  IdentityRegistrationInput,
  IdentityRegistrationResult,
  IdentityRegistrationResponse,
} from '../types/identityRegistration.types'

/**
 * Rutas públicas del registro de identidad (HU-069). El estudiante no tiene cuenta: las peticiones no
 * llevan la sesión (`skipAuth`) aunque en el navegador haya alguien conectado. El token viaja en el
 * cuerpo, nunca en la URL de la API.
 */

/** Abre el enlace sin gastarlo. 404 si el token no es válido. */
export async function openIdentityLink(token: string, signal?: AbortSignal): Promise<IdentityLinkInfo> {
  const response = await apiPost<IdentityLinkResponse>('/registro-identidad/consultar', { token }, { skipAuth: true, signal })

  return response.data
}

/** Envía el registro. 410 si el enlace venció mientras el formulario estaba abierto; 422 por campo. */
export async function submitIdentityRegistration(input: IdentityRegistrationInput): Promise<IdentityRegistrationResult> {
  const body = new FormData()
  body.append('token', input.token)
  body.append('confirmacion', '1')
  body.append('ci_numero', input.ciNumero)
  body.append('ci_complemento', input.ciComplemento)
  body.append('foto', input.foto)

  const response = await apiPost<IdentityRegistrationResponse>('/registro-identidad', body, { skipAuth: true })

  return response.data.estado
}

/** Miniatura del registro enviado; solo existe si el servidor muestra el registro enviado (CA-11). */
export async function fetchSentPhoto(token: string, signal?: AbortSignal): Promise<Blob> {
  return apiPost<Blob>('/registro-identidad/foto', { token }, { skipAuth: true, responseType: 'blob', signal })
}
