import {
  ATTENDANCE_ELIGIBILITIES,
  ATTENDANCE_STATUSES,
  ATTENDANCE_STUDENT_TYPES,
  ATTENDANCE_UNASSIGNED_ROOM,
  type ExamAttendanceFilters,
} from '../types/examAttendance.types'

export const ATTENDANCE_FILTER_KEYS = ['q', 'carrera', 'ambiente', 'habilitacion', 'estado_ingreso', 'tipo_estudiante', 'expulsados'] as const
export const ATTENDANCE_SEARCH_MAX_LENGTH = 100
const MAX_FILTER_ID = 2_147_483_647

export function clearAttendanceFilters(params: URLSearchParams) {
  ATTENDANCE_FILTER_KEYS.forEach((key) => params.delete(key))
  params.delete('page')
}

export function boundedAttendanceId(value: string | null, max = Number.MAX_SAFE_INTEGER) {
  if (!value || !/^[1-9]\d*$/.test(value)) return undefined
  const id = Number(value)
  return id <= max ? id : undefined
}

export function attendanceFilters(params: URLSearchParams): ExamAttendanceFilters {
  const room = params.get('ambiente')

  return {
    q: params.get('q')?.trim().slice(0, ATTENDANCE_SEARCH_MAX_LENGTH).trimEnd() || undefined,
    carrera: boundedAttendanceId(params.get('carrera'), MAX_FILTER_ID),
    ambiente: room === ATTENDANCE_UNASSIGNED_ROOM ? room : boundedAttendanceId(room, MAX_FILTER_ID),
    habilitacion: ATTENDANCE_ELIGIBILITIES.find((value) => value === params.get('habilitacion')),
    estado_ingreso: ATTENDANCE_STATUSES.find((value) => value === params.get('estado_ingreso')),
    tipo_estudiante: ATTENDANCE_STUDENT_TYPES.find((value) => value === params.get('tipo_estudiante')),
    expulsados: params.get('expulsados') === '1' ? '1' : undefined,
    page: boundedAttendanceId(params.get('page'), 100_000) ?? 1,
  }
}
