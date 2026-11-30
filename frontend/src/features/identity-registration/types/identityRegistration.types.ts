/** Registro de identidad estudiantil por enlace (HU-069). Contrato en docs/api/registro-identidad.md. */

export type IdentityLinkState = 'VIGENTE' | 'USADO' | 'VENCIDO'

export interface IdentityLinkStudent {
  nombre_completo: string
  cod_sis: string
}

/** Lo que devuelve abrir el enlace. El vigente trae los datos del estudiante; el usado, solo la fecha de envío (CA-11). */
export type IdentityLinkInfo =
  | { estado: 'VIGENTE'; estudiante: IdentityLinkStudent; periodo: string | null; vence_en: string }
  | { estado: 'USADO'; fecha_envio: string }
  | { estado: 'VENCIDO' }

export interface IdentityLinkResponse {
  data: IdentityLinkInfo
}

export type IdentityRegistrationResult = 'REGISTRADO' | 'YA_COMPLETADO'

export interface IdentityRegistrationResponse {
  data: { estado: IdentityRegistrationResult }
  mensaje?: string
}

export interface IdentityRegistrationInput {
  token: string
  ciNumero: string
  ciComplemento: string
  foto: File
}

/** Campos del formulario que pueden mostrar un error junto a sí. */
export type IdentityField = 'confirmacion' | 'ci_numero' | 'ci_complemento' | 'foto'

export type IdentityFieldErrors = Partial<Record<IdentityField, string>>
