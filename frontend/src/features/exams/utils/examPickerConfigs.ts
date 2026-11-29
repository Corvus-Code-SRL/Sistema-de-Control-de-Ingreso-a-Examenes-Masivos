import type { ExamStatus } from '../types/exams.types'
import { EXAM_STATUS } from '../types/exams.types'

/** Qué entrada del menú abre el selector: qué exámenes ofrece y a dónde lleva el elegido. */
export interface ExamPickerConfig {
  /** Estados del examen que se ofrecen. */
  states: readonly ExamStatus[]
  title: string
  subtitle: string
  /** Último tramo de las migas de pan y título móvil. */
  breadcrumb: string
  selectLabel: string
  submitLabel: string
  emptyTitle: string
  emptyDescription: string
  destination: (examId: number) => string
}

export const ASSISTANTS_EXAM_PICKER: ExamPickerConfig = {
  states: [EXAM_STATUS.PROGRAMADO, EXAM_STATUS.EN_CURSO],
  title: 'Habilitar auxiliar para el examen',
  subtitle:
    'Elija el examen para habilitar auxiliares de grupo o crear auxiliares temporales. Solo aparecen sus exámenes ' +
    'programados o en curso.',
  breadcrumb: 'Habilitar auxiliar',
  selectLabel: 'Examen',
  submitLabel: 'Continuar',
  emptyTitle: 'No tiene exámenes para habilitar auxiliares',
  emptyDescription:
    'Registre un examen: podrá habilitar a sus auxiliares mientras esté programado o en curso.',
  destination: (examId) => `/examenes/${examId}/auxiliares`,
}

export const EDIT_EXAM_PICKER: ExamPickerConfig = {
  states: [EXAM_STATUS.PROGRAMADO],
  title: 'Editar examen',
  subtitle: 'Elija el examen que desea modificar. Solo aparecen sus exámenes programados.',
  breadcrumb: 'Editar examen',
  selectLabel: 'Examen',
  submitLabel: 'Continuar',
  emptyTitle: 'No tiene exámenes programados para editar',
  emptyDescription: 'Registre un examen: mientras esté programado podrá modificar sus datos.',
  destination: (examId) => `/examenes/${examId}/editar`,
}
