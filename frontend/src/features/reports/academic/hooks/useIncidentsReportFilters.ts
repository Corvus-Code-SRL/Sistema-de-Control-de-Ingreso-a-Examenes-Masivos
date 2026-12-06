import { useCallback, useEffect, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'
import type { IncidentState, IncidentsReportFilters, IncidentTypeFilter } from '../types/incidentsReport.types'

export const DEFAULT_RANGE_DAYS = 30

const STATES: IncidentState[] = ['APROBADO', 'PENDIENTE', 'RECHAZADO', 'NO_REPORTADO']
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/
const ID = /^[1-9]\d{0,8}$/

function iso(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${month}-${day}`
}

/** YYYY-MM-DD de hoy (en la zona local del navegador). */
export function todayIso(): string {
  return iso(new Date())
}

/** YYYY-MM-DD de hoy menos `days` días. */
export function isoDaysAgo(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() - days)

  return iso(date)
}

function validDate(value: string | null): value is string {
  return value !== null && ISO_DATE.test(value)
}

function idOf(value: string | null): number | null {
  return value !== null && ID.test(value) ? Number(value) : null
}

function typeOf(value: string | null): IncidentTypeFilter | null {
  if (value === 'AJENO') return 'AJENO'

  return idOf(value)
}

function stateOf(value: string | null): IncidentState | null {
  return STATES.find((state) => state === value) ?? null
}

function parseFilters(params: URLSearchParams, defaults: { desde: string; hasta: string }): IncidentsReportFilters {
  const desde = params.get('desde')
  const hasta = params.get('hasta')
  const pageRaw = params.get('page')
  const facultad = idOf(params.get('facultad'))

  return {
    desde: validDate(desde) ? desde : defaults.desde,
    hasta: validDate(hasta) ? hasta : defaults.hasta,
    facultad,
    // Una carrera sin facultad no tiene sentido en el filtro: se elige primero la facultad.
    carrera: facultad === null ? null : idOf(params.get('carrera')),
    tipo: typeOf(params.get('tipo')),
    estado: stateOf(params.get('estado')),
    page: pageRaw !== null && /^[1-9]\d{0,5}$/.test(pageRaw) ? Number(pageRaw) : 1,
  }
}

function toParams(next: IncidentsReportFilters, defaults: { desde: string; hasta: string }): URLSearchParams {
  const result = new URLSearchParams()

  if (next.desde !== defaults.desde) result.set('desde', next.desde)
  if (next.hasta !== defaults.hasta) result.set('hasta', next.hasta)
  if (next.facultad !== null) result.set('facultad', String(next.facultad))
  if (next.carrera !== null) result.set('carrera', String(next.carrera))
  if (next.tipo !== null) result.set('tipo', String(next.tipo))
  if (next.estado !== null) result.set('estado', next.estado)
  if (next.page !== 1) result.set('page', String(next.page))

  return result
}

/**
 * Filtros del reporte en la URL para que sobrevivan a la recarga y se puedan compartir. Un valor inválido se
 * reemplaza por el default sin avisar. Rango por defecto: los últimos 30 días. Cambiar un filtro vuelve a la
 * primera página; cambiar la facultad quita la carrera.
 */
export function useIncidentsReportFilters() {
  const [searchParams, setSearchParams] = useSearchParams()
  const defaults = useMemo(() => ({ desde: isoDaysAgo(DEFAULT_RANGE_DAYS), hasta: todayIso() }), [])
  const filters = useMemo(() => parseFilters(searchParams, defaults), [searchParams, defaults])

  // La URL queda siempre en su forma canónica, sin sumar entradas al historial.
  useEffect(() => {
    const wanted = toParams(filters, defaults)

    if (wanted.toString() !== searchParams.toString()) {
      setSearchParams(wanted, { replace: true })
    }
  }, [searchParams, filters, defaults, setSearchParams])

  const update = useCallback(
    (next: IncidentsReportFilters) => setSearchParams(toParams(next, defaults)),
    [setSearchParams, defaults]
  )

  const setRange = useCallback(
    (desde: string, hasta: string) => update({ ...filters, desde, hasta, page: 1 }),
    [filters, update]
  )
  const setFaculty = useCallback(
    (facultad: number | null) => update({ ...filters, facultad, carrera: null, page: 1 }),
    [filters, update]
  )
  const setCareer = useCallback(
    (carrera: number | null) => update({ ...filters, carrera, page: 1 }),
    [filters, update]
  )
  const setType = useCallback(
    (tipo: IncidentTypeFilter | null) => update({ ...filters, tipo, page: 1 }),
    [filters, update]
  )
  const setState = useCallback(
    (estado: IncidentState | null) => update({ ...filters, estado, page: 1 }),
    [filters, update]
  )
  const setPage = useCallback((page: number) => update({ ...filters, page }), [filters, update])

  return { filters, setRange, setFaculty, setCareer, setType, setState, setPage }
}
