import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApiOnce, mockApiWith } from '@/test/http'
import { ATTENDANCE_UNASSIGNED_ROOM } from '../types/examAttendance.types'
import type { ExamAttendanceDetailResponse, ExamAttendanceExam } from '../types/examAttendance.types'
import { examAttendanceService } from './examAttendanceService'

const exam: ExamAttendanceExam = {
  id_examen: 7,
  nombre_examen: 'Primer parcial',
  estado: 'PROGRAMADO',
  ingreso_abierto_en: '2026-11-29T11:30:00Z',
  fecha: '2026-11-29',
  hora_inicio: '08:00',
  hora_fin: null,
  materia: { id_materia: 2, nombre: 'Cálculo II', codigo: 'MAT-102' },
  grupos: [{ id_grupo: 4, num_grupo: '01' }],
  ambientes: [],
}

const detail: ExamAttendanceDetailResponse = {
  data: {
    id_examen: exam.id_examen,
    nombre_examen: exam.nombre_examen,
    estado: exam.estado,
    ingreso_abierto_en: exam.ingreso_abierto_en,
    grupos: exam.grupos.map((group) => ({ ...group, docente: 'Rojas Ana' })),
    lista_por_grupo: false,
    id_ambiente_asignado: null,
    estudiantes: [{
      id_estudiante: 9,
      cod_sis: '202600901',
      nombre_completo: 'Muñoz Ávila José',
      carrera: { id_carrera: 3, nombre: 'Informática' },
      grupo: exam.grupos[0],
      id_ambiente: null,
      ambiente: null,
      origen_ambiente: null,
      estado_habilitacion: 'CASO_ESPECIAL',
      estado_ingreso: 'PENDIENTE',
      hora_ingreso: null,
      es_excepcional: false,
      expulsado_en: null,
    }],
  },
  meta: {
    current_page: 2,
    last_page: 2,
    per_page: 50,
    total: 51,
    estadisticas: { total: 120, habilitados: 120, no_habilitados: 0, a_tiempo: 40, con_retraso: 10, pendientes: 70, ausentes: 0, expulsados: 0 },
    filtros: {
      carreras: [{ id_carrera: 3, nombre: 'Informática' }],
      ambientes: [{ id_ambiente: null, nro_aula: 'Sin ambiente asignado' }],
      habilitaciones: ['CASO_ESPECIAL', 'HABILITADO'],
      estados_ingreso: ['A_TIEMPO', 'CON_RETRASO', 'PENDIENTE'],
    },
  },
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('examAttendanceService', () => {
  it('consulta el catálogo y devuelve las tarjetas que autorizó el servidor', async () => {
    const { calls } = mockApiWith(() => ({ body: { data: [exam] } }))

    await expect(examAttendanceService.listAttendanceExams()).resolves.toEqual([exam])

    expect(calls).toHaveLength(1)
    expect(calls[0].method).toBe('GET')
    expect(new URL(calls[0].url).pathname).toMatch(/\/examenes\/seguimiento-ingreso$/)
  })

  it('envía los filtros y devuelve filas, paginación, estadísticas y opciones', async () => {
    const { calls } = mockApiWith(() => ({ body: detail }))
    const query = 'Muñoz % _ \\ & José'
    const filters = {
      q: query,
      carrera: 3,
      ambiente: ATTENDANCE_UNASSIGNED_ROOM,
      habilitacion: 'CASO_ESPECIAL',
      estado_ingreso: 'PENDIENTE',
      tipo_estudiante: 'regular',
      page: 2,
    } as const

    await expect(examAttendanceService.getAttendance(7, filters)).resolves.toEqual(detail)

    expect(calls).toHaveLength(1)
    expect(calls[0].method).toBe('GET')
    const url = new URL(calls[0].url)
    expect(url.pathname).toMatch(/\/examenes\/7\/seguimiento-ingreso$/)
    expect(Object.fromEntries(url.searchParams)).toEqual({ ...filters, carrera: '3', page: '2' })
  })

  it('omite la búsqueda en blanco y los filtros que no se eligieron', async () => {
    const { calls } = mockApiWith(() => ({ body: detail }))

    await examAttendanceService.getAttendance(7, { q: '   ', ambiente: 5 })

    expect(Object.fromEntries(new URL(calls[0].url).searchParams)).toEqual({ ambiente: '5' })
  })

  it.each(['catálogo', 'detalle'] as const)('permite cancelar la petición de %s', async (request) => {
    vi.stubGlobal('fetch', vi.fn((_url: RequestInfo | URL, options?: RequestInit) => {
      return new Promise<Response>((_resolve, reject) => {
        options?.signal?.addEventListener('abort', () => reject(new DOMException('Cancelada', 'AbortError')), {
          once: true,
        })
      })
    }))
    const controller = new AbortController()
    const pending = request === 'catálogo'
      ? examAttendanceService.listAttendanceExams(controller.signal)
      : examAttendanceService.getAttendance(7, {}, controller.signal)
    const aborted = expect(pending).rejects.toMatchObject({ name: 'AbortError' })

    controller.abort()

    await aborted
  })

  it.each([401, 403, 409, 422])('conserva el estado HTTP %i del detalle', async (status) => {
    mockApiOnce({ status, body: { message: 'El seguimiento no está disponible.' } })

    await expect(examAttendanceService.getAttendance(7)).rejects.toMatchObject({
      status, message: 'El seguimiento no está disponible.',
    })
  })

  it('conserva Retry-After cuando el detalle alcanza la cuota', async () => {
    mockApiOnce({ status: 429, body: { message: 'Too Many Attempts.' }, headers: { 'Retry-After': '5' } })

    await expect(examAttendanceService.getAttendance(7)).rejects.toMatchObject({ status: 429, retryAfter: 5 })
  })
})
