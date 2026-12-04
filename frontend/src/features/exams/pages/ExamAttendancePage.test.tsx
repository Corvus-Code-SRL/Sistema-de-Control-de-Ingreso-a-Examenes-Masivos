import type { ReactNode } from 'react'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { env } from '@/config/env'
import { ApiError } from '@/lib/api-client'
import { EXAM_ATTENDANCE_CATALOG_PATH, EXAM_ATTENDANCE_DETAIL_PATH } from '../examAttendancePaths'
import { examAttendanceService } from '../services/examAttendanceService'
import type { ExamAttendanceDetailResponse, ExamAttendanceExam } from '../types/examAttendance.types'
import { ExamAttendanceCatalogPage } from './ExamAttendanceCatalogPage'
import { ExamAttendancePage } from './ExamAttendancePage'

vi.mock('@/components/layout/AppShell', () => ({
  AppShell: ({ children }: { children: ReactNode }) => <main>{children}</main>,
}))
vi.mock('../services/examAttendanceService', () => ({
  examAttendanceService: { listAttendanceExams: vi.fn(), getAttendance: vi.fn() },
}))

const exam: ExamAttendanceExam = {
  id_examen: 8,
  nombre_examen: 'Parcial de Matemáticas',
  materia: { id_materia: 1, nombre: 'Matemáticas', codigo: 'MAT101' },
  fecha: '2026-10-29',
  hora_inicio: '10:00',
  hora_fin: null,
  estado: 'PROGRAMADO',
  ingreso_abierto_en: '2026-10-29T09:30:00-04:00',
  grupos: [{ id_grupo: 5, num_grupo: '2' }],
  ambientes: [{ id_ambiente: 4, nro_aula: '691A' }],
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
      id_estudiante: 24,
      cod_sis: '202400012',
      nombre_completo: 'Pérez Rojas Ana',
      carrera: { id_carrera: 3, nombre: 'Informática' },
      grupo: exam.grupos[0],
      id_ambiente: 4,
      ambiente: '691A',
      origen_ambiente: 'real',
      estado_habilitacion: 'CASO_ESPECIAL',
      estado_ingreso: 'CON_RETRASO',
      hora_ingreso: null,
      es_excepcional: true,
      expulsado_en: '2026-10-29T14:40:00Z',
    }],
  },
  meta: {
    current_page: 1,
    last_page: 3,
    per_page: 50,
    total: 120,
    estadisticas: { total: 125, habilitados: 111, no_habilitados: 14, a_tiempo: 60, con_retraso: 23, pendientes: 29, ausentes: 0, expulsados: 1 },
    filtros: {
      carreras: [{ id_carrera: 3, nombre: 'Informática' }],
      ambientes: [...exam.ambientes, { id_ambiente: null, nro_aula: 'Sin ambiente asignado' }],
      habilitaciones: ['HABILITADO', 'CASO_ESPECIAL'],
      estados_ingreso: ['PENDIENTE', 'CON_RETRASO'],
    },
  },
}

const POLL = env.attendancePollIntervalMs
const detailPath = '/examenes/8/seguimiento-ingreso'
const list = vi.mocked(examAttendanceService.listAttendanceExams)
const show = vi.mocked(examAttendanceService.getAttendance)

function atPage(page: number): ExamAttendanceDetailResponse {
  return { ...detail, meta: { ...detail.meta, current_page: page } }
}

function TestLocation() {
  return <output aria-label="Consulta en la URL">{useLocation().search}</output>
}

function renderPages(url: string) {
  return render(
    <MemoryRouter initialEntries={[url]}>
      <TestLocation />
      <Routes>
        <Route path={EXAM_ATTENDANCE_CATALOG_PATH} element={<ExamAttendanceCatalogPage />} />
        <Route path={EXAM_ATTENDANCE_DETAIL_PATH} element={<ExamAttendancePage />} />
      </Routes>
    </MemoryRouter>,
  )
}

beforeEach(() => vi.resetAllMocks())

describe('HU-066: vistas de seguimiento de ingreso', () => {
  it('muestra el contexto de los exámenes del catálogo y abre la nómina correspondiente', async () => {
    list.mockResolvedValue([exam, { ...exam, id_examen: 9, nombre_examen: 'Segundo parcial', estado: 'EN_CURSO', hora_fin: '12:00' }])
    show.mockResolvedValue(detail)
    renderPages(EXAM_ATTENDANCE_CATALOG_PATH)

    const [first, second] = await screen.findAllByRole('article')
    expect(first).toHaveTextContent('Ingreso abierto')
    expect(first).toHaveTextContent('Matemáticas')
    expect(first).toHaveTextContent('29/10/2026 · 10:00')
    expect(first).toHaveTextContent('Grupos: 2')
    expect(first).toHaveTextContent('Ambientes: 691A')
    expect(second).toHaveTextContent('En curso')
    expect(second).toHaveTextContent('10:00–12:00')
    await userEvent.click(within(first).getByRole('link', { name: /Consultar seguimiento/ }))
    expect(await screen.findByRole('table', { name: 'Estudiantes del examen' })).toBeInTheDocument()
    expect(show).toHaveBeenCalledWith(8, expect.objectContaining({ page: 1 }), expect.any(AbortSignal))
  })

  it('permite reintentar un error del catálogo y distingue un catálogo vacío', async () => {
    list.mockRejectedValueOnce(new ApiError(500, 'Consulta fallida')).mockResolvedValueOnce([])
    renderPages(EXAM_ATTENDANCE_CATALOG_PATH)

    expect(await screen.findByRole('alert')).toHaveTextContent('Consulta fallida')
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))
    expect(await screen.findByText('No tiene exámenes para consultar')).toBeInTheDocument()
  })

  it('muestra las ocho columnas y los siete indicadores con la página que devuelve la API', async () => {
    show.mockResolvedValue(atPage(2))
    renderPages(`${detailPath}?q=P%C3%A9rez&carrera=3&ambiente=4&habilitacion=CASO_ESPECIAL&estado_ingreso=CON_RETRASO&page=2`)

    const table = await screen.findByRole('table')
    expect(within(table).getAllByRole('columnheader').map((node) => node.textContent)).toEqual([
      'Código SIS', 'Apellidos y nombres', 'Carrera', 'Grupo', 'Ambiente',
      'Habilitación', 'Estado de ingreso', 'Hora de ingreso',
    ])
    const row = within(table).getByRole('row', { name: /Pérez Rojas Ana/ })
    expect(row).toHaveTextContent('Excepcional')
    expect(row).toHaveTextContent('691AReal')
    expect(row).toHaveTextContent('Caso especial')
    expect(row).toHaveTextContent('Con retrasoExpulsado')
    expect(within(row).getAllByRole('cell')[7]).toHaveTextContent('—')
    const stats = screen.getByLabelText('Estadísticas de ingreso')
    expect(within(stats).getAllByRole('definition').map((node) => node.textContent)).toEqual(['125', '111', '14', '60', '23', '29', '1'])
    expect(screen.getByText('Mostrando 51–100 de 120 estudiantes')).toBeInTheDocument()
    expect(screen.getByRole('searchbox')).toHaveValue('Pérez')
    expect(screen.getByRole('combobox', { name: 'Ambiente' })).toHaveTextContent('691A')
    expect(show).toHaveBeenCalledWith(8, {
      q: 'Pérez', carrera: 3, ambiente: 4, habilitacion: 'CASO_ESPECIAL', estado_ingreso: 'CON_RETRASO',
      tipo_estudiante: undefined, page: 2,
    }, expect.any(AbortSignal))
  })

  it('conserva los filtros al paginar y reinicia la página al filtrar y limpiar', async () => {
    const empty = { data: { ...detail.data, estudiantes: [] }, meta: { ...detail.meta, current_page: 1, last_page: 1, total: 0 } }
    show.mockResolvedValueOnce(atPage(2))
      .mockResolvedValueOnce(atPage(3))
      .mockResolvedValueOnce(empty)
      .mockResolvedValueOnce(detail)
    renderPages(`${detailPath}?carrera=3&estado_ingreso=CON_RETRASO&page=2`)

    await userEvent.click(await screen.findByRole('button', { name: 'Siguiente' }))
    expect(await screen.findByText('Mostrando 101–120 de 120 estudiantes')).toBeInTheDocument()
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ carrera: 3, estado_ingreso: 'CON_RETRASO', page: 3 }), expect.any(AbortSignal))
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent('?carrera=3&estado_ingreso=CON_RETRASO&page=3')

    await userEvent.click(screen.getByRole('combobox', { name: 'Ambiente' }))
    await userEvent.click(await screen.findByRole('option', { name: 'Sin ambiente asignado' }))
    expect(await screen.findByText('No hay estudiantes que coincidan')).toBeInTheDocument()
    expect(screen.getByLabelText('Estadísticas de ingreso')).toHaveTextContent('125')
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ carrera: 3, ambiente: 'sin_asignar', page: 1 }), expect.any(AbortSignal))
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent('?carrera=3&estado_ingreso=CON_RETRASO&ambiente=sin_asignar')

    await userEvent.click(screen.getByRole('button', { name: 'Limpiar filtros' }))
    expect(await screen.findByRole('table')).toBeInTheDocument()
    expect(screen.getByLabelText('Consulta en la URL')).toBeEmptyDOMElement()
  })

  it('selecciona el tipo de estudiante desde la página 2 y lo quita al limpiar los filtros', async () => {
    show.mockResolvedValueOnce(atPage(2)).mockResolvedValue(detail)
    renderPages(`${detailPath}?q=Ana&carrera=3&page=2`)

    const select = await screen.findByRole('combobox', { name: 'Tipo de estudiante' })
    expect(select).toHaveTextContent('Todos los estudiantes')
    await userEvent.click(select)
    expect(await screen.findByRole('option', { name: 'Regulares' })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('option', { name: 'Excepcionales' }))

    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument()
    expect(select).toHaveTextContent('Excepcionales')
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent('?q=Ana&carrera=3&tipo_estudiante=excepcional')
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({
      q: 'Ana', carrera: 3, tipo_estudiante: 'excepcional', page: 1,
    }), expect.any(AbortSignal))

    await userEvent.click(screen.getByRole('button', { name: 'Limpiar filtros' }))
    expect(await screen.findByRole('table')).toBeInTheDocument()
    expect(select).toHaveTextContent('Todos los estudiantes')
    expect(screen.getByLabelText('Consulta en la URL')).toBeEmptyDOMElement()
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ tipo_estudiante: undefined, page: 1 }), expect.any(AbortSignal))
  })

  it('cancela una búsqueda sustituida y descarta su respuesta tardía', async () => {
    let resolveOld = (_response: ExamAttendanceDetailResponse) => {}
    show.mockResolvedValueOnce(atPage(2))
      .mockImplementationOnce(() => new Promise((resolve) => { resolveOld = resolve }))
      .mockResolvedValueOnce({ ...detail, data: { ...detail.data, estudiantes: [{ ...detail.data.estudiantes[0], nombre_completo: 'López Luis' }] } })
    renderPages(`${detailPath}?page=2`)

    const search = await screen.findByRole('searchbox')
    fireEvent.change(search, { target: { value: 'Pérez' } })
    expect(screen.getByText('Cargando resultados')).toBeInTheDocument()
    expect(screen.queryByRole('table')).toBeNull()
    await waitFor(() => expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ q: 'Pérez', page: 1 }), expect.any(AbortSignal)))
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent('?q=P%C3%A9rez')
    const oldSignal = show.mock.calls[1][2]

    fireEvent.change(search, { target: { value: 'López' } })
    expect(oldSignal?.aborted).toBe(true)
    expect(await screen.findAllByText('López Luis')).not.toHaveLength(0)
    await act(async () => { resolveOld(detail) })
    expect(screen.queryAllByText('Pérez Rojas Ana')).toHaveLength(0)
  })

  it('cancela la carga inicial del detalle al volver al catálogo', async () => {
    show.mockImplementation(() => new Promise(() => {}))
    list.mockResolvedValue([])
    renderPages(detailPath)

    expect(screen.getByText('Cargando estudiantes del examen')).toBeInTheDocument()
    const signal = show.mock.calls[0][2]
    await userEvent.click(screen.getByRole('link', { name: 'Volver al catálogo' }))
    expect(signal?.aborted).toBe(true)
    expect(await screen.findByText('No tiene exámenes para consultar')).toBeInTheDocument()
  })

  it('muestra el error del detalle conservando la consulta para reintentar', async () => {
    show.mockRejectedValueOnce(new ApiError(500, 'No se pudo consultar el examen')).mockResolvedValueOnce(atPage(2))
    renderPages(`${detailPath}?carrera=3&page=2`)

    expect(await screen.findByRole('alert')).toHaveTextContent('No se pudo consultar el examen')
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))
    expect(await screen.findByRole('table')).toBeInTheDocument()
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ carrera: 3, page: 2 }), expect.any(AbortSignal))
  })
})

describe('HU-066: filtros, grupos y examen finalizado', () => {
  const second = { id_grupo: 6, num_grupo: '10', docente: null }
  const byGroup: ExamAttendanceDetailResponse = {
    ...detail,
    data: {
      ...detail.data,
      lista_por_grupo: true,
      grupos: [...detail.data.grupos, second],
      estudiantes: [
        detail.data.estudiantes[0],
        { ...detail.data.estudiantes[0], id_estudiante: 25, nombre_completo: 'Soto Luis', grupo: second },
      ],
    },
  }
  const finished: ExamAttendanceDetailResponse = {
    ...detail,
    data: {
      ...detail.data,
      estado: 'FINALIZADO',
      estudiantes: [{ ...detail.data.estudiantes[0], estado_ingreso: 'AUSENTE', expulsado_en: null }],
    },
    meta: { ...detail.meta, estadisticas: { ...detail.meta.estadisticas, pendientes: 0, ausentes: 29 } },
  }

  it.each([
    ['No habilitados (14)', 'habilitacion', 'NO_HABILITADO'],
    ['Expulsados (1)', 'expulsados', '1'],
  ])('aplica y quita el filtro rápido %s', async (name, key, value) => {
    show.mockResolvedValue(detail)
    renderPages(detailPath)
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name }))
    await waitFor(() => expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ [key]: value, page: 1 }), expect.any(AbortSignal)))
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent(`?${key}=${value}`)
    expect(await screen.findByRole('button', { name })).toHaveAttribute('aria-pressed', 'true')
    await user.click(screen.getByRole('button', { name }))
    await waitFor(() => expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent(/^$/))
  })

  it('separa la lista por grupo, con el docente de cada uno', async () => {
    show.mockResolvedValue(byGroup)
    renderPages(detailPath)
    const first = await screen.findByRole('region', { name: 'Grupo 2' })
    const other = screen.getByRole('region', { name: 'Grupo 10' })
    expect(first).toHaveTextContent('Docente: Rojas Ana')
    expect(first).toHaveTextContent('Pérez Rojas Ana')
    expect(first).not.toHaveTextContent('Soto Luis')
    expect(other).toHaveTextContent('Docente: Sin docente asignado')
    expect(other).toHaveTextContent('Soto Luis')
  })

  it('muestra un examen finalizado de solo lectura, con ausentes y sin seguir consultando', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] })
    try {
      show.mockResolvedValue(finished)
      renderPages(detailPath)
      await act(async () => { await vi.advanceTimersByTimeAsync(0) })
      expect(screen.getByText(/seguimiento es de solo lectura/)).toBeInTheDocument()
      const totals = screen.getByLabelText('Estadísticas de ingreso')
      expect(totals).toHaveTextContent('Ausentes29')
      expect(totals).not.toHaveTextContent('Pendientes')
      expect(within(screen.getByRole('table')).getByText('Ausente')).toBeInTheDocument()
      expect(screen.queryByRole('button', { name: /Reportar|Registrar situación/ })).not.toBeInTheDocument()
      await act(async () => { await vi.advanceTimersByTimeAsync(POLL * 4) })
      expect(show).toHaveBeenCalledTimes(1)
    } finally {
      vi.useRealTimers()
    }
  })

  it('abre directamente el examen de un enlace ?examen= y no muestra CI', async () => {
    show.mockResolvedValue(detail)
    renderPages(`${EXAM_ATTENDANCE_CATALOG_PATH}?examen=8`)
    expect(await screen.findByRole('table', { name: 'Estudiantes del examen' })).toBeInTheDocument()
    expect(list).not.toHaveBeenCalled()
    expect(document.body).not.toHaveTextContent(/\bCI\b|Carnet/)
  })
})

describe('HU-066: nómina en tabla y en tarjetas', () => {
  it('muestra los mismos datos en la tabla de escritorio y en las tarjetas móviles', async () => {
    show.mockResolvedValue(detail)
    renderPages(detailPath)

    const table = await screen.findByRole('table', { name: 'Estudiantes del examen' })
    const cards = screen.getByRole('list', { name: 'Estudiantes del examen' })
    expect(table.closest('[role="region"]')).toHaveClass('hidden', 'md:block')
    expect(cards).toHaveClass('md:hidden')

    const [card] = within(cards).getAllByRole('listitem')
    for (const text of ['Pérez Rojas Ana', '202400012', 'Excepcional', 'Con retraso', 'Expulsado',
      '691A', 'Real', 'Caso especial', 'Informática']) {
      expect(card).toHaveTextContent(text)
      expect(table).toHaveTextContent(text)
    }
    expect(within(card).getByText('Grupo').nextElementSibling).toHaveTextContent('2')
    expect(within(card).getByText('Hora de ingreso').nextElementSibling).toHaveTextContent('—')
  })

  it('muestra una tarjeta por estudiante con ambiente y carrera pendientes', async () => {
    const [student] = detail.data.estudiantes
    show.mockResolvedValue({
      ...detail,
      data: { ...detail.data, estudiantes: [
        student,
        { ...student, id_estudiante: 25, nombre_completo: 'Gómez Luna Eva', ambiente: null, origen_ambiente: null,
          carrera: null, es_excepcional: false, expulsado_en: null, hora_ingreso: '10:05', estado_ingreso: 'A_TIEMPO' },
      ] },
    })
    renderPages(detailPath)

    const cards = within(await screen.findByRole('list', { name: 'Estudiantes del examen' })).getAllByRole('listitem')
    expect(cards).toHaveLength(2)
    expect(cards[1]).toHaveTextContent('Sin ambiente asignado')
    expect(cards[1]).toHaveTextContent('10:05')
    expect(cards[1]).toHaveTextContent('A tiempo')
    expect(cards[1]).not.toHaveTextContent('Expulsado')
  })

  it('conserva búsqueda, filtros y paginación junto a las tarjetas', async () => {
    show.mockResolvedValue(detail)
    renderPages(detailPath)

    await screen.findByRole('list', { name: 'Estudiantes del examen' })
    expect(screen.getByRole('searchbox')).toBeInTheDocument()
    expect(screen.getByLabelText('Carrera')).toBeInTheDocument()
    expect(screen.getByText('Página 1 de 3')).toBeInTheDocument()
  })
})

describe('HU-066: actualización automática de las vistas', () => {
  beforeEach(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] }))
  afterEach(() => vi.useRealTimers())

  async function advance(ms: number) {
    await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
  }

  it('actualiza en el intervalo configurado con la misma consulta, sin ocultar la tabla ni superponer peticiones', async () => {
    show.mockResolvedValueOnce(atPage(2)).mockImplementation(() => new Promise(() => {}))
    const url = '?q=Ana&carrera=3&ambiente=4&habilitacion=CASO_ESPECIAL&estado_ingreso=CON_RETRASO&tipo_estudiante=excepcional&page=2'
    const view = renderPages(`${detailPath}${url}`)
    await advance(POLL - 1)
    expect(show).toHaveBeenCalledTimes(1)

    await advance(1)
    expect(show).toHaveBeenCalledTimes(2)
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ tipo_estudiante: 'excepcional', page: 2 }), expect.any(AbortSignal))
    expect(show.mock.calls[1]?.slice(0, 2)).toEqual(show.mock.calls[0]?.slice(0, 2))
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent(url)
    expect(screen.getByRole('table')).toBeInTheDocument()
    await advance(POLL * 3)
    expect(show).toHaveBeenCalledTimes(2)
    view.unmount()
    expect(show.mock.calls[1][2]?.aborted).toBe(true)
  })

  it('respeta un Retry-After superior a 30 segundos aunque cambien los filtros', async () => {
    show.mockResolvedValueOnce(detail)
      .mockRejectedValueOnce(new ApiError(429, 'Límite de consultas', {}, undefined, { retryAfter: 45 }))
      .mockResolvedValue(detail)
    renderPages(detailPath)
    await advance(POLL)
    expect(screen.getByText(/reintentando en 45 s/)).toBeInTheDocument()
    expect(screen.getByRole('table')).toBeInTheDocument()
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'Ana' } })
    await advance(44_999)
    expect(show).toHaveBeenCalledTimes(2)
    await advance(1)
    expect(show).toHaveBeenCalledTimes(3)
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ q: 'Ana' }), expect.any(AbortSignal))
    expect(screen.queryByText(/reintentando en/)).toBeNull()
  })

  it.each([
    [403, 'Sin permiso'],
    [409, 'La consulta del examen ha terminado'],
  ])('borra el detalle y detiene las consultas ante un %s', async (status, message) => {
    show.mockResolvedValueOnce(detail).mockRejectedValueOnce(new ApiError(status, 'El examen dejó de estar disponible'))
    renderPages(detailPath)
    await advance(POLL)
    expect(screen.getByText(message)).toBeInTheDocument()
    expect(screen.queryByRole('table')).toBeNull()
    expect(screen.queryByLabelText('Estadísticas de ingreso')).toBeNull()
    expect(screen.queryByRole('button', { name: 'Reintentar' })).toBeNull()
    await advance(POLL * 3)
    expect(show).toHaveBeenCalledTimes(2)
  })

  it('mantiene visible un examen en curso después del horario y lo retira cuando la API lo excluye', async () => {
    list.mockResolvedValueOnce([{ ...exam, estado: 'EN_CURSO', hora_fin: '12:00' }]).mockResolvedValueOnce([])
    renderPages(EXAM_ATTENDANCE_CATALOG_PATH)
    await advance(0)
    expect(screen.getByRole('article')).toHaveTextContent('En curso')
    await advance(POLL)
    expect(screen.queryByRole('article')).toBeNull()
    expect(screen.getByText('No tiene exámenes para consultar')).toBeInTheDocument()
  })

  it('conserva la página que el backend ajusta si baja el número de resultados', async () => {
    const reduced = { ...detail, meta: { ...detail.meta, last_page: 2, current_page: 2, total: 62 } }
    show.mockResolvedValueOnce(atPage(3)).mockResolvedValue(reduced)
    renderPages(`${detailPath}?carrera=3&page=3`)
    await advance(0)
    expect(screen.getByText('Página 3 de 3')).toBeInTheDocument()
    await advance(POLL)
    expect(screen.getByText('Página 2 de 2')).toBeInTheDocument()
    expect(screen.getByLabelText('Consulta en la URL')).toHaveTextContent('?carrera=3&page=2')
    await advance(POLL)
    expect(show).toHaveBeenLastCalledWith(8, expect.objectContaining({ carrera: 3, page: 2 }), expect.any(AbortSignal))
  })
})
