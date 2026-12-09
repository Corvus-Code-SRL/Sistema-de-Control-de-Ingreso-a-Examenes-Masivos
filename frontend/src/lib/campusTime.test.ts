import { describe, expect, it } from 'vitest'
import {
  CAMPUS_TIME_ZONE,
  formatCampusDate,
  formatCampusDateTime,
  formatCampusShortDateTime,
  formatCampusTime,
} from './campusTime'

// 14:05 UTC es 10:05 en la sede (UTC-4).
const INSTANT = '2026-11-13T14:05:00Z'

describe('hora de la sede', () => {
  it('usa la zona de Bolivia', () => {
    expect(CAMPUS_TIME_ZONE).toBe('America/La_Paz')
  })

  it('convierte un instante UTC a la hora de la sede', () => {
    expect(formatCampusTime(INSTANT)).toBe('10:05')
    expect(formatCampusDate(INSTANT)).toBe('13/11/2026')
    expect(formatCampusDateTime(INSTANT)).toBe('13/11/2026 10:05')
    expect(formatCampusShortDateTime(INSTANT)).toBe('13/11 10:05')
  })

  it('respeta el cambio de día: 01:30 UTC es la noche anterior en la sede', () => {
    expect(formatCampusDateTime('2026-11-14T01:30:00Z')).toBe('13/11/2026 21:30')
  })

  it('entiende instantes con desplazamiento', () => {
    expect(formatCampusDateTime('2026-11-13T10:05:00-04:00')).toBe('13/11/2026 10:05')
    expect(formatCampusDateTime('2026-11-13T14:05:00+00:00')).toBe('13/11/2026 10:05')
  })

  it('usa 24 horas, también a medianoche', () => {
    expect(formatCampusTime('2026-11-13T04:00:00Z')).toBe('00:00')
    expect(formatCampusTime('2026-11-13T03:59:00Z')).toBe('23:59')
  })

  it.each([null, undefined, '', 'no es fecha'])('un valor ausente o inválido (%s) muestra un guion', (value) => {
    expect(formatCampusTime(value)).toBe('—')
    expect(formatCampusDate(value)).toBe('—')
    expect(formatCampusDateTime(value)).toBe('—')
    expect(formatCampusShortDateTime(value)).toBe('—')
  })
})
