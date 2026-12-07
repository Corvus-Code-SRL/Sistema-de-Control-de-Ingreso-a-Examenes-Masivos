import { env } from '@/config/env'
import { LOGIN_PATH } from '@/features/auth'
import {
  SHARE_FILE_PREFIX,
  SHARE_MESSAGE_HEADER,
  SHARE_VALIDITY_NOTICE,
} from './temporaryAssistantTexts'

/** Lo que el mensaje dice de la cuenta; la contraseña solo vive en memoria mientras el diálogo está abierto. */
export interface ShareableCredentials {
  assistantName: string
  examName: string | null
  classroomName: string | null
  code: string
  password: string
}

/** Dirección de ingreso: la del despliegue (`VITE_PUBLIC_APP_URL`) o, sin ella, el origen de la página. */
export function loginUrl(): string {
  return `${env.publicAppUrl}${LOGIN_PATH}`
}

/** Mensaje con todo lo que necesita la persona que usará la cuenta; las líneas sin dato se omiten. */
export function buildShareMessage(credentials: ShareableCredentials, url: string = loginUrl()): string {
  const lines: Array<string | null> = [
    SHARE_MESSAGE_HEADER,
    `Auxiliar: ${credentials.assistantName}`,
    credentials.examName ? `Examen: ${credentials.examName}` : null,
    credentials.classroomName ? `Ambiente: ${credentials.classroomName}` : null,
    `Código: ${credentials.code}`,
    `Contraseña: ${credentials.password}`,
    `Ingreso: ${url}`,
    SHARE_VALIDITY_NOTICE,
  ]

  return lines.filter((line): line is string => line !== null).join('\n')
}

export function whatsappShareUrl(message: string): string {
  return `https://wa.me/?text=${encodeURIComponent(message)}`
}

export function telegramShareUrl(message: string, url: string = loginUrl()): string {
  return `https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(message)}`
}

/** Nombre del archivo descargable: lleva el código de la cuenta, nunca la contraseña. */
export function shareFileName(code: string): string {
  return `${SHARE_FILE_PREFIX}-${code.toLowerCase()}.txt`
}

/** ¿El navegador ofrece el menú de compartir del sistema (celulares y algunos escritorios)? */
export function canNativeShare(message: string): boolean {
  if (typeof navigator === 'undefined' || typeof navigator.share !== 'function') return false

  return typeof navigator.canShare !== 'function' || navigator.canShare({ text: message })
}
