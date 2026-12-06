export const EXAM_ATTENDANCE_CATALOG_PATH = '/examenes/seguimiento-ingreso'
export const EXAM_ATTENDANCE_DETAIL_PATH = '/examenes/:examId/seguimiento-ingreso'

export const examAttendancePath = (examId: string | number) =>
  EXAM_ATTENDANCE_DETAIL_PATH.replace(':examId', encodeURIComponent(examId))
