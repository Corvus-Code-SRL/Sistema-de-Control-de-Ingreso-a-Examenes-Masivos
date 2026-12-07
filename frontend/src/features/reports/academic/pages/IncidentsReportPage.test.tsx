import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useLocation } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith, type RecordedRequest } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import type { Career, Faculty, FaultType, IncidentRecord } from '../types/incidentsReport.types'
import { INCIDENTS_REPORT_PATH, IncidentsReportPage } from './IncidentsReportPage'

const FACULTIES: Faculty[] = [
  { id_facultad: 7, nombre: 'FCyT', codigo: 'FCYT' },
  { id_facultad: 9, nombre: 'FCE', codigo: 'FCE' },
]

const CAREERS: Career[] = [
  { id_carrera: 12, nombre: 'Ing. de Sistemas', codigo: 'SIS', id_facultad: 7 },
  { id_carrera: 13, nombre: 'Economía', codigo: 'ECO', id_facultad: 9 },
]

const TYPES: FaultType[] = [
  { id_falta: 1, nombre: 'Copia en examen', descripcion: null },
  { id_falta: 2, nombre: 'Suplantación de identidad', descripcion: null },
]

function incident(overrides: Partial<IncidentRecord> = {}): IncidentRecord {
  return {
    origen: 'REPORTE',
    id: 1,
    fecha: '15/10/2026 08:12',
    cod_sis: '202178004',
    estudiante: 'Sergio Vargas Ibáñez',
    carrera: 'Ing. de Sistemas',
    examen: 'Base de Datos I – 1P',
    tipo: 'Suplantación de identidad',
    estado: 'APROBADO',
    estado_etiqueta: 'Aprobada',
    ...overrides,
  }
}

const RECORDS: IncidentRecord[] = [
  incident(),
  incident({
    id: 2,
    estudiante: 'Lucía Salazar Terán',
    cod_sis: '202216630',
    estado: 'PENDIENTE',
    estado_etiqueta: 'Pendiente',
  }),
  incident({
    origen: 'INTENTO',
    id: 3,
    estudiante: 'Rodrigo Choque Mamani',
    cod_sis: '202305512',
    tipo: 'Intento de ingreso a examen ajeno',
    estado: 'NO_REPORTADO',
    estado_etiqueta: 'No reportado',
  }),
]

function stubApi(options: { records?: IncidentRecord[]; listFail?: boolean; careersFail?: boolean } = {}) {
  const records = options.records ?? RECORDS

  return mockApiWith((request: RecordedRequest) => {
    const path = new URL(request.url).pathname.replace(/^.*\/api/, '')

    if (path === '/facultades') return { body: { data: FACULTIES } }
    if (path === '/administracion/carreras') {
      return options.careersFail ? { status: 500, body: { message: 'Error' } } : { body: { data: CAREERS } }
    }
    if (path === '/tipos-falta') return { body: { data: TYPES } }
    if (path === '/reportes/incidencias/pdf' || path === '/reportes/incidencias/excel') return { body: new Blob(['x']) }

    if (path === '/reportes/incidencias') {
      if (options.listFail) return { status: 500, body: { message: 'No se pudo cargar el reporte.' } }

      return {
        body: {
          data: records,
          meta: {
            current_page: 1,
            last_page: 1,
            per_page: 10,
            from: records.length === 0 ? null : 1,
            to: records.length === 0 ? null : records.length,
            total: records.length,
            total_estudiantes: records.length,
            total_aprobadas: records.filter((r) => r.estado === 'APROBADO').length,
            total_pendientes: records.filter((r) => r.estado === 'PENDIENTE').length,
            total_rechazadas: 0,
            total_no_reportadas: records.filter((r) => r.estado === 'NO_REPORTADO').length,
          },
        },
      }
    }

    return undefined
  })
}

function LocationProbe() {
  const { pathname, search } = useLocation()

  return <output data-testid="location">{`${pathname}${search}`}</output>
}

function renderPage(route = INCIDENTS_REPORT_PATH) {
  return renderWithRouter(
    <>
      <IncidentsReportPage />
      <LocationProbe />
    </>,
    { route, path: INCIDENTS_REPORT_PATH }
  )
}

const location = () => screen.getByTestId('location').textContent

function setDateInput(input: HTMLElement, value: string) {
  const nativeSetter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value')!.set!
  nativeSetter.call(input, value)
  fireEvent.input(input)
  fireEvent.change(input)
}

beforeEach(() => {
  // Lejos de los rangos de las pruebas, para que el rango por defecto no coincida con ellos.
  vi.setSystemTime(new Date('2026-11-15T12:00:00Z'))
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('IncidentsReportPage', () => {
  it('muestra filtros, totales y las incidencias con su tipo y estado', async () => {
    stubApi()
    renderPage()

    expect(screen.getByRole('heading', { name: 'Reporte de incidencias' })).toBeInTheDocument()
    expect(screen.getByRole('combobox', { name: 'Facultad' })).toBeInTheDocument()
    expect(screen.getByRole('combobox', { name: 'Carrera' })).toBeDisabled()
    expect(screen.getByRole('combobox', { name: 'Tipo de incidencia' })).toBeInTheDocument()
    expect(screen.getByRole('combobox', { name: 'Estado' })).toBeInTheDocument()

    const table = within(await screen.findByRole('table'))
    const rows = table.getAllByRole('row').slice(1)

    expect(rows).toHaveLength(3)
    expect(within(rows[2]).getByText('Intento de ingreso a examen ajeno')).toBeInTheDocument()
    expect(within(rows[2]).getByText('No reportado')).toBeInTheDocument()
    expect(within(screen.getByTestId('stat-total')).getByText('3')).toBeInTheDocument()
    expect(within(screen.getByTestId('stat-aprobadas')).getByText('1')).toBeInTheDocument()
    expect(within(screen.getByTestId('stat-no-reportadas')).getByText('1')).toBeInTheDocument()
  })

  it('en móvil la misma información sale como tarjetas', async () => {
    stubApi()
    renderPage()
    await screen.findByRole('table')

    const cards = within(screen.getByRole('list', { name: 'Incidencias del reporte' })).getAllByRole('listitem')

    expect(cards).toHaveLength(3)
    expect(within(cards[0]).getByText(/202178004 · 15\/10\/2026 08:12/)).toBeInTheDocument()
  })

  it('«Generar» aplica el rango y lo deja en la URL', async () => {
    const user = userEvent.setup()
    stubApi()
    renderPage()
    await screen.findByRole('table')

    setDateInput(screen.getByLabelText('Desde'), '2026-10-01')
    setDateInput(screen.getByLabelText('Hasta'), '2026-10-15')
    await user.click(screen.getByRole('button', { name: 'Generar' }))

    await waitFor(() => expect(location()).toBe(`${INCIDENTS_REPORT_PATH}?desde=2026-10-01&hasta=2026-10-15`))
  })

  it('con «desde» posterior a «hasta» muestra el error y deshabilita «Generar»', async () => {
    stubApi()
    renderPage()
    await screen.findByRole('table')

    setDateInput(screen.getByLabelText('Desde'), '2026-10-31')
    setDateInput(screen.getByLabelText('Hasta'), '2026-10-01')

    expect(await screen.findByText('La fecha de inicio debe ser anterior a la fecha de fin.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Generar' })).toBeDisabled()
  })

  it('la carrera solo ofrece las de la facultad elegida y cambiar la facultad la quita', async () => {
    const user = userEvent.setup()
    stubApi()
    renderPage(`${INCIDENTS_REPORT_PATH}?facultad=7&carrera=12`)
    await screen.findByRole('table')

    await user.click(screen.getByRole('combobox', { name: 'Carrera' }))
    expect(await screen.findByRole('option', { name: 'Ing. de Sistemas' })).toBeInTheDocument()
    expect(screen.queryByRole('option', { name: 'Economía' })).not.toBeInTheDocument()
    await user.keyboard('{Escape}')

    await user.click(screen.getByRole('combobox', { name: 'Facultad' }))
    await user.click(await screen.findByRole('option', { name: 'FCE' }))

    await waitFor(() => expect(location()).toBe(`${INCIDENTS_REPORT_PATH}?facultad=9`))
  })

  it('el tipo «intento a examen ajeno» y el estado quedan en la URL', async () => {
    const user = userEvent.setup()
    stubApi()
    renderPage()
    await screen.findByRole('table')

    await user.click(screen.getByRole('combobox', { name: 'Tipo de incidencia' }))
    await user.click(await screen.findByRole('option', { name: 'Intento de ingreso a examen ajeno' }))
    await waitFor(() => expect(location()).toBe(`${INCIDENTS_REPORT_PATH}?tipo=AJENO`))

    await user.click(screen.getByRole('combobox', { name: 'Estado' }))
    await user.click(await screen.findByRole('option', { name: 'No reportado' }))
    await waitFor(() => expect(location()).toBe(`${INCIDENTS_REPORT_PATH}?tipo=AJENO&estado=NO_REPORTADO`))
  })

  it('descarga el PDF y el Excel con los filtros actuales', async () => {
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:fake') })
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: vi.fn() })
    const user = userEvent.setup()
    const api = stubApi()
    renderPage(`${INCIDENTS_REPORT_PATH}?desde=2026-10-01&hasta=2026-10-15&facultad=7`)
    await screen.findByRole('table')

    const called = (suffix: string) => api.calls.some((call) => new URL(call.url).pathname.endsWith(suffix))

    await user.click(screen.getByRole('button', { name: /descargar pdf/i }))
    await waitFor(() => expect(called('/reportes/incidencias/pdf')).toBe(true))

    // Mientras baja un archivo los dos botones se deshabilitan: se espera a que vuelvan.
    const excelButton = screen.getByRole('button', { name: /descargar excel/i })
    await waitFor(() => expect(excelButton).toBeEnabled())
    await user.click(excelButton)
    await waitFor(() => expect(called('/reportes/incidencias/excel')).toBe(true))

    const excel = api.calls.find((call) => new URL(call.url).pathname.endsWith('/excel'))!
    expect(new URL(excel.url).searchParams.get('facultad')).toBe('7')
  })

  it('sin datos muestra el mensaje de vacío', async () => {
    stubApi({ records: [] })
    renderPage()

    expect(
      await screen.findByText('No hubo incidencias ni intentos de ingreso a exámenes ajenos con estos filtros.')
    ).toBeInTheDocument()
    expect(screen.queryByRole('table')).not.toBeInTheDocument()
  })

  it('un error del servidor muestra el ErrorState con reintentar', async () => {
    stubApi({ listFail: true })
    renderPage()

    expect(await screen.findByRole('button', { name: /reintentar/i })).toBeInTheDocument()
  })

  it('valores inválidos en la URL caen a los defaults y se reemplazan', async () => {
    stubApi()
    renderPage(`${INCIDENTS_REPORT_PATH}?facultad=abc&carrera=5&tipo=x&estado=y&page=0&desde=x`)

    await screen.findByRole('table')
    await waitFor(() => expect(location()).toBe(INCIDENTS_REPORT_PATH))
  })
})
