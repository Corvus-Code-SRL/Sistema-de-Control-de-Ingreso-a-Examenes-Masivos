/** Valores de public.categoria_examen. */
export type ExamCategory = 'REGULAR' | 'MESA';

import type { ExamStatus } from '@/types/exam.types';

/** Valores de public.estado_examen (el tipo vive en `@/types` porque también lo usa `components/common`). */
export type { ExamStatus };

/** Los mismos valores en tiempo de ejecución, para comparar sin literales sueltos. */
export const EXAM_STATUS = {
  PROGRAMADO: 'PROGRAMADO',
  EN_CURSO: 'EN_CURSO',
  FINALIZADO: 'FINALIZADO',
  CANCELADO: 'CANCELADO',
} as const satisfies Record<ExamStatus, ExamStatus>;

/**
 * Par materia-carrera seleccionable. La misma materia puede estar en varias
 * carreras, por eso la opción siempre lleva la carrera.
 */
export interface SubjectCareerOption {
  id_carrera: number;
  id_materia: number;
  nombre: string;
  codigo: string;
  carrera: string;
  es_mia: boolean;
}

export interface Classroom {
  id_ambiente: number;
  nro_aula: string;
  capacidad: number;
  ubicacion?: string;
}

export interface Group {
  id_grupo: number;
  num_grupo: string;
  gestion: string;
  estado: string;
  id_carrera: number;
  id_materia: number;
  cantidad_estudiantes: number;
  tiene_nomina: boolean;
}

export interface ExamType {
  id_tipo_examen: number;
  nombre: string;
  categoria: ExamCategory;
}

export interface OfficialExamSchedule {
  id_examen: number;
  nombre_examen: string;
  fecha: string | null;
  estado: ExamStatus;
  inicio_programado?: string | null;
  fin_programado_en?: string | null;
  fin_efectivo_en?: string | null;
  fin_vigente_en?: string | null;
  horario_ampliado?: boolean;
  minutos_ampliacion?: number | null;
  ampliado_en?: string | null;
  /** Minutos que el servidor permite ampliar; vacío cuando el examen ya no admite ampliación. */
  opciones_ampliacion?: number[];
  plazo_cierre_automatico_en?: string | null;
  hora_servidor_en?: string;
  fin_real_en?: string | null;
  tipo_cierre?: 'MANUAL' | 'AUTOMATICO' | null;
  fin_automatico?: boolean;
  es_creador?: boolean;
  /** Solo en el horario del auxiliar y mientras el examen está en curso (HU-038). */
  cronometro_iniciado_en?: string | null;
  cronometro_vence_en?: string | null;
  materia?: { id_materia: number; nombre: string; codigo: string };
  carrera?: { id_carrera: number; nombre: string };
  grupos?: Group[];
  hora_inicio?: string;
  hora_fin?: string;
  duracion?: number;
}

export interface Exam extends OfficialExamSchedule {
  fecha: string;
  hora_inicio: string;
  hora_fin: string;
  duracion: number;
  minutos_apertura?: number;
  normas: string | null;
  /** Cuándo se abrió el control de ingreso; null mientras no abre. */
  ingreso_abierto_en?: string | null;
  ingreso_ordinario_cerrado_en?: string | null;
  /** Control abierto: con apertura, sin cierre ordinario y el examen PROGRAMADO o EN_CURSO. */
  control_ingreso_abierto?: boolean;
  id_tipo_examen: number;
  id_carrera: number;
  id_materia: number;
  id_usuario_docente: string;
  /** El docente que creó el examen lo administra; un colaborador (HU-027) solo lo ve y lo controla. */
  es_creador: boolean;
  tipo_examen?: ExamType;
  ambientes?: Classroom[];
}

export interface ExamFormOptions {
  materias: SubjectCareerOption[];
  ambientes: Classroom[];
  grupos: Group[];
}

/** La materia se elige por id; la carrera sirve como referencia válida del catálogo. */
export interface SubjectCareerKey {
  id_carrera: number;
  id_materia: number;
}

export interface CreateExamFormData {
  nombre_examen: string;
  materia: SubjectCareerKey | null;
  categoria: ExamCategory;
  fecha: string;
  hora_inicio: string;
  duracion: number;
  minutos_apertura?: number | null;
  ambientes: number[];
  grupos: number[];
  normas: string;
}

export interface CreateExamDto {
  nombre_examen: string;
  id_carrera: number;
  id_materia: number;
  categoria: ExamCategory;
  fecha: string;
  hora_inicio: string;
  duracion: number;
  minutos_apertura?: number;
  ambientes: number[];
  grupos: number[];
  normas?: string;
  /** Reenvío tras revisar nombre duplicado o superposición de horario/ambiente. */
  confirmar_advertencias?: boolean;
}

export type CreateExamPayload = CreateExamDto;

/** La info general se edita sin tocar los grupos: eso pasa por assignGroups. */
export interface UpdateExamDto {
  nombre_examen: string;
  id_carrera: number;
  id_materia: number;
  categoria: ExamCategory;
  fecha: string;
  hora_inicio: string;
  duracion: number;
  minutos_apertura?: number;
  ambientes: number[];
  normas?: string;
  confirmar_advertencias?: boolean;
}

export type UpdateExamPayload = UpdateExamDto;

export interface AssignGroupsPayload {
  grupos: number[];
}

export interface StepValidationResult {
  isValid: boolean;
  errors: Record<string, string>;
  warnings: Record<string, string>;
}
