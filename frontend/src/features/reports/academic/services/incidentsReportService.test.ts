import { afterEach, describe, expect, it, vi } from 'vitest'
import { mockApiWith } from '@/test/http'
import { getIncidentsReport, getIncidentsReportFile, INCIDENTS_REPORT_PER_PAGE } from './incidentsReportService'
import { getCareers, getFaultTypes } from './reportCatalogService'

const SAMPLE_ROW = {
  origen: 'REPORTE',
  id: 9921,
  fecha: '15/10/2026 08:12',
  cod_sis: '202178004',
  estudiante: 'Sergio Vargas Ibáñez',
  carrera: 'Ing. de Sistemas',
  examen: 'Base de Datos I – 1P',
  tipo: 'Suplantación de identidad',
  estado: 'APROBADO',
  estado_etiqueta: 'Aprobada',
}

const SAMPLE_META = {
  current_page: 1,
  last_page: 1,
  per_page: 10,
  from: 1,
  to: 1,
  total: 1,
  total_estudiantes: 1,
  total_aprobadas: 1,
  total_pendientes: 0,
  total_rechazadas: 0,
  total_no_reportadas: 0,
}

const FILTERS = {
  desde: '2026-10-01',
  hasta: '2026-10-31',
  facultad: 7,
  carrera: 12,
  tipo: 'AJENO' as const,
  estado: 'NO_REPORTADO' as const,
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('incidentsReportService', () => {
  it('pide el reporte con todos los filtros, la página y el tamaño de página', async () => {
    const api = mockApiWith(() => ({ body: { data: [SAMPLE_ROW], meta: SAMPLE_META } }))

    const page = await getIncidentsReport({ ...FILTERS, page: 2 })
    const url = new URL(api.calls[0].url)

    expect(url.pathname).toMatch(/\/reportes\/incidencias$/)
    expect(Object.fromEntries(url.searchParams)).toEqual({
      desde: '2026-10-01',
      hasta: '2026-10-31',
      facultad: '7',
      carrera: '12',
      tipo: 'AJENO',
      estado: 'NO_REPORTADO',
      page: '2',
      per_page: String(INCIDENTS_REPORT_PER_PAGE),
    })
    expect(page.stats).toEqual({ total: 1, estudiantes: 1, aprobadas: 1, pendientes: 0, noReportadas: 0 })
    expect(page.items).toEqual([SAMPLE_ROW])
  })

  it('no manda los filtros vacíos', async () => {
    const api = mockApiWith(() => ({ body: { data: [], meta: { ...SAMPLE_META, total: 0 } } }))

    await getIncidentsReport({
      desde: '2026-10-01',
      hasta: '2026-10-31',
      facultad: null,
      carrera: null,
      tipo: null,
      estado: null,
      page: 1,
    })
    const params = new URL(api.calls[0].url).searchParams

    expect(['facultad', 'carrera', 'tipo', 'estado'].some((key) => params.has(key))).toBe(false)
  })

  it('pide el PDF y el Excel como archivo con los mismos filtros, sin página', async () => {
    const api = mockApiWith(() => ({ body: new Blob(['x']) }))

    await expect(getIncidentsReportFile('pdf', FILTERS)).resolves.toBeInstanceOf(Blob)
    await expect(getIncidentsReportFile('excel', FILTERS)).resolves.toBeInstanceOf(Blob)

    expect(new URL(api.calls[0].url).pathname).toMatch(/\/reportes\/incidencias\/pdf$/)
    expect(new URL(api.calls[1].url).pathname).toMatch(/\/reportes\/incidencias\/excel$/)
    expect(new URL(api.calls[1].url).searchParams.has('page')).toBe(false)
  })

  it('pide los catálogos de carreras y de tipos de falta', async () => {
    const api = mockApiWith(({ url }) => {
      if (url.includes('/administracion/carreras')) {
        return { body: { data: [{ id_carrera: 12, nombre: 'Ing. de Sistemas', codigo: 'SIS', id_facultad: 7 }] } }
      }

      return { body: { data: [{ id_falta: 3, nombre: 'Copia en examen', descripcion: null }] } }
    })

    await expect(getCareers()).resolves.toHaveLength(1)
    await expect(getFaultTypes()).resolves.toEqual([{ id_falta: 3, nombre: 'Copia en examen', descripcion: null }])
    expect(new URL(api.calls[1].url).pathname).toMatch(/\/tipos-falta$/)
  })
})
