export interface Classroom {
  id_ambiente: number
  nro_aula: string
  capacidad: number
  ubicacion: string
  activo: boolean
}

export interface ClassroomFormState {
  nro_aula: string
  capacidad: string
  ubicacion: string
}

export interface ClassroomListResponse {
  data: Classroom[]
  meta: {
    current_page: number
    per_page: number
    total: number
    last_page: number
  }
}

/** Una página del catálogo, tal como la paginó el servidor. */
export interface ClassroomsPage {
  classrooms: Classroom[]
  page: number
  perPage: number
  total: number
  totalPages: number
}

export interface ClassroomResponse {
  data: Classroom
}

export interface ClassroomValidationErrors {
  nro_aula?: string[]
  capacidad?: string[]
  ubicacion?: string[]
}
