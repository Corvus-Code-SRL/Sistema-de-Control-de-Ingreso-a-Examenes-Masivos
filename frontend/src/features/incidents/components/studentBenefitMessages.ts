import type { WorkspaceExam } from '../types/exam-workspace.types'

/** Textos del acceso «Registrar estudiante con beneficio» (HU-057). */
export const STUDENT_BENEFIT_MESSAGES = {
  emptyTitle: 'No tiene exámenes en curso para registrar beneficios',
  emptyDescription:
    'Los beneficios se registran solo mientras el examen está en curso. Cuando inicie uno aparecerá aquí.',
  noStudents: 'No hay estudiantes presentes para este filtro.',
  registered: 'Beneficio registrado',
  confirmTitle: 'Registrar estudiante con beneficio',
  confirmNote: 'El beneficio queda registrado con su nombre y la hora actual, y no se puede deshacer.',
  failed: 'No se pudo registrar el beneficio. Intente nuevamente.',
  changed: 'El examen o el estudiante cambió. Se actualizó la vista; seleccione nuevamente al estudiante.',
} as const

export const STUDENT_BENEFIT_STATE_LABELS: Record<WorkspaceExam['estado'], string> = {
  EN_CURSO: 'En curso',
}
