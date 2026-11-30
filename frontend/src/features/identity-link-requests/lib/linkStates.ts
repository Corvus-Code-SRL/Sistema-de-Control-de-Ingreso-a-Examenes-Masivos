import type { RosterStudentLink, StateFilter, StudentLinkState } from '../types/identityLinkRequest.types'

export const STATE_LABELS: Record<StudentLinkState, string> = {
  REGISTRADO: 'Registrado',
  ENLACE_VIGENTE: 'Enlace vigente',
  EN_COLA: 'En cola',
  PENDIENTE: 'Pendiente',
  ERROR_ENVIO: 'Error de envío',
  REQUIERE_REVISION: 'Requiere revisión',
}

/** Clases por estado, solo con tokens del sistema de diseño. */
export const STATE_CLASSES: Record<StudentLinkState, string> = {
  REGISTRADO: 'bg-ok-soft text-ok-fg',
  ENLACE_VIGENTE: 'bg-info-soft text-info',
  EN_COLA: 'bg-neutral-soft text-neutral-fg',
  PENDIENTE: 'bg-warn-soft text-warn-fg',
  ERROR_ENVIO: 'bg-danger-soft text-danger-fg',
  REQUIERE_REVISION: 'bg-danger-soft text-danger-fg',
}

export const FILTER_ORDER: StateFilter[] = [
  'TODOS',
  'PENDIENTE',
  'ERROR_ENVIO',
  'REQUIERE_REVISION',
  'EN_COLA',
  'ENLACE_VIGENTE',
  'REGISTRADO',
]

/** Bolivia no cambia de hora: siempre UTC-4. */
const LA_PAZ_OFFSET_MS = -4 * 60 * 60 * 1000

/**
 * «03/12» en la hora de La Paz. Se arma a mano: Intl con 'es-BO' no da los dos dígitos en todos los
 * navegadores ni en Node de Windows.
 */
export function shortDate(iso: string): string {
  const local = new Date(new Date(iso).getTime() + LA_PAZ_OFFSET_MS)
  const two = (value: number) => String(value).padStart(2, '0')

  return `${two(local.getUTCDate())}/${two(local.getUTCMonth() + 1)}`
}

/** Texto de la columna «Detalle». Nunca muestra tokens ni enlaces (CA-2, CA-8). */
export function stateDetail(student: RosterStudentLink): string {
  switch (student.estado) {
    case 'REGISTRADO':
      return student.registrado_en ? `Registró el ${shortDate(student.registrado_en)}` : 'Ya registró su identidad'
    case 'ENLACE_VIGENTE': {
      const until = student.vence_en ? `Vence el ${shortDate(student.vence_en)}` : 'Enlace enviado'
      return student.solicitado_por_otro ? `${until} · lo pidió otro docente` : until
    }
    case 'EN_COLA':
      return 'Saldrá en los próximos minutos'
    case 'ERROR_ENVIO':
      return student.fecha_envio
        ? `El correo no se pudo enviar el ${shortDate(student.fecha_envio)}`
        : 'El correo no se pudo enviar'
    case 'REQUIERE_REVISION':
      return 'No se sabe si el correo salió; puede reenviarlo'
    default:
      return student.enlace_vencido && student.vence_en
        ? `Su enlace venció el ${shortDate(student.vence_en)} sin registrarse`
        : 'Todavía no se le envió'
  }
}

export function filterStudents(students: RosterStudentLink[], filter: StateFilter): RosterStudentLink[] {
  return filter === 'TODOS' ? students : students.filter((student) => student.estado === filter)
}
