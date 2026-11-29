import type { TemporaryAccountState } from '@/lib/temporaryAccount'
import type { ExamClassroom } from './assistant.types'

/** Auxiliar temporal de un examen, como lo lista GET /examenes/{id}/auxiliares-temporales (HU-067). */
export interface TemporaryAssistant {
  id_usuario: string
  nombre_completo: string
  ci: string
  /** Código de acceso TMP más 4 dígitos. */
  cod_sis: string
  ambiente: ExamClassroom | null
  /** Instante ISO en que vence: las 23:59:59 del día del examen, hora de La Paz. */
  vence_en: string
  estado: TemporaryAccountState
  motivo_fin: string | null
  /** «Desactivado por el docente», «Examen cancelado»…; nulo mientras la cuenta siga vigente. */
  motivo_fin_etiqueta: string | null
}

/** `estado` y `editable` los decide el backend: la vista nunca los deduce de la hora ni de la fecha. */
export interface TemporaryAssistantsData {
  estado: 'PROGRAMADO' | 'EN_CURSO' | 'FINALIZADO' | 'CANCELADO'
  editable: boolean
  ambientes: ExamClassroom[]
  auxiliares: TemporaryAssistant[]
}

/** Datos que escribe el docente; el teléfono es opcional y el ambiente solo hace falta con varios. */
export interface NewTemporaryAssistant {
  nombre: string
  apellidos: string
  ci: string
  telefono: string | null
  id_ambiente: number | null
}

/**
 * Credenciales que entrega el servidor al crear la cuenta o regenerar su contraseña. Es la única respuesta que
 * lleva la contraseña: no se vuelve a pedir ni se guarda.
 */
export interface GeneratedCredentials {
  id_usuario: string
  nombre_completo: string
  ci: string
  cod_sis: string
  id_ambiente: number | null
  contrasenia: string
}

/** Campos del formulario de creación que el servidor puede rechazar. */
export type TemporaryAssistantField = 'nombre' | 'apellidos' | 'ci' | 'telefono' | 'id_ambiente'

export type TemporaryAssistantErrors = Partial<Record<TemporaryAssistantField, string>>

/** Qué se hace sobre una cuenta ya creada. */
export type TemporaryAssistantActionKind = 'regenerate' | 'deactivate'
