import type { AttendanceEligibility, AttendanceRoomOrigin, AttendanceStatus } from '../types/examAttendance.types'

/** Etiquetas y tokens de color compartidos por la tabla y las tarjetas del seguimiento de ingreso. */
export const ELIGIBILITY: Record<AttendanceEligibility, { label: string; tone: string }> = {
  HABILITADO: { label: 'Habilitado', tone: 'border-ok-border bg-ok-soft text-ok-fg' },
  NO_HABILITADO: { label: 'No habilitado', tone: 'border-danger-border bg-danger-soft text-danger-fg' },
  CASO_ESPECIAL: { label: 'Caso especial', tone: 'border-info-border bg-info-soft text-info' },
}

export const ENTRY_STATUS: Record<AttendanceStatus, { label: string; tone: string }> = {
  PENDIENTE: { label: 'Pendiente', tone: 'bg-neutral-soft text-neutral-fg' },
  A_TIEMPO: { label: 'A tiempo', tone: 'border-ok-border bg-ok-soft text-ok-fg' },
  CON_RETRASO: { label: 'Con retraso', tone: 'border-warn-border bg-warn-soft text-warn-fg' },
  AUSENTE: { label: 'Ausente', tone: 'border-danger-border bg-danger-soft text-danger-fg' },
  NO_APLICA: { label: 'No aplica', tone: 'bg-muted text-muted-foreground' },
}

export const ROOM_ORIGIN: Record<AttendanceRoomOrigin, string> = {
  real: 'Real',
  excepcional: 'Asignado al excepcional',
  planificado: 'Planificado',
  disponible: 'Disponible',
}
