import { EXAM_STATUS, type OfficialExamSchedule } from '../types/exams.types'

export const EXAM_CONTROL_PATH = '/examenes/control'

export function examControlPath(examId?: string | number | null): string {
  return examId ? `${EXAM_CONTROL_PATH}?examen=${encodeURIComponent(examId)}` : EXAM_CONTROL_PATH
}
const CAMPUS_TIME_ZONE = 'America/La_Paz'
const minutesToMs = 60_000
const campusTime = new Intl.DateTimeFormat('es-BO', {
  timeZone: CAMPUS_TIME_ZONE, hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})
const campusDay = new Intl.DateTimeFormat('es-BO', { timeZone: CAMPUS_TIME_ZONE, dateStyle: 'short' })
const campusDateTime = new Intl.DateTimeFormat('es-BO', {
  timeZone: CAMPUS_TIME_ZONE, dateStyle: 'short', timeStyle: 'short', hourCycle: 'h23',
})

export function examSchedulePhase(exam: OfficialExamSchedule, now: number) {
  if (exam.estado === EXAM_STATUS.FINALIZADO) return 'closed'
  if (exam.estado !== EXAM_STATUS.EN_CURSO) return 'inactive'
  if (now >= Date.parse(exam.plazo_cierre_automatico_en ?? '')) return 'pending-close'
  if (now >= Date.parse(exam.fin_efectivo_en ?? '')) {
    return exam.horario_ampliado ? 'extended-end' : 'scheduled-end'
  }
  return exam.horario_ampliado ? 'extended' : 'running'
}

export function canManageExamSchedule(exam: OfficialExamSchedule, now: number, action: 'finish' | 'extend') {
  if (exam.es_creador !== true || exam.estado !== EXAM_STATUS.EN_CURSO) return false
  const phase = examSchedulePhase(exam, now)
  if (action === 'finish') return phase !== 'pending-close'
  return phase === 'scheduled-end'
    && Boolean(exam.fin_programado_en && exam.plazo_cierre_automatico_en)
    && (exam.opciones_ampliacion?.length ?? 0) > 0
}

export function formatScheduleTime(value?: string | null, reference?: string | null): string {
  if (!value) return '—'
  const date = new Date(value)
  if (!Number.isFinite(date.getTime())) return '—'
  const referenceDate = new Date(reference ?? '')
  if (Number.isFinite(referenceDate.getTime()) && campusDay.format(date) === campusDay.format(referenceDate)) {
    return campusTime.format(date)
  }
  return campusDateTime.format(date)
}

export function previewExtendedEnd(originalEnd: string, minutes: number): string | null {
  const end = Date.parse(originalEnd) + minutes * minutesToMs
  return Number.isFinite(end) ? new Date(end).toISOString() : null
}

export function getSelectedExam(exams: OfficialExamSchedule[], examId: string | null) {
  return exams.find((exam) => String(exam.id_examen) === examId) ?? exams[0]
}
