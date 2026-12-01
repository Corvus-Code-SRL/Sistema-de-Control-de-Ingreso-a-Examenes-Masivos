import { describe, expect, it } from 'vitest'
import {
  addDays,
  addMonths,
  clampDate,
  displayToIso,
  fullDateName,
  isoToDisplay,
  maskDate,
  monthGrid,
  parseIso,
  weekdayFromMonday,
} from './calendarDate'

describe('calendarDate: fechas que existen', () => {
  it('respeta los años bisiestos, incluidos los de siglo', () => {
    expect(parseIso('2028-02-29')).not.toBeNull()
    expect(parseIso('2000-02-29')).not.toBeNull()
    expect(parseIso('2026-02-29')).toBeNull()
    expect(parseIso('2100-02-29')).toBeNull()
  })

  it('rechaza días y meses que no existen', () => {
    for (const value of ['2026-04-31', '2026-13-01', '2026-00-10', '2026-01-00', '26-01-01', '']) {
      expect(parseIso(value)).toBeNull()
    }
  })

  it('al escribir solo acepta años de 1900 a 2100', () => {
    expect(displayToIso('01/01/1900')).toBe('1900-01-01')
    expect(displayToIso('31/12/2100')).toBe('2100-12-31')
    expect(displayToIso('31/12/1899')).toBeNull()
    expect(displayToIso('01/01/2101')).toBeNull()
    expect(displayToIso('31/12/9999')).toBeNull()
    expect(displayToIso('01/01/0026')).toBeNull()
  })
})

describe('calendarDate: cuentas', () => {
  it('cruza meses y años sin correr el día', () => {
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01')
    expect(addDays('2027-01-01', -1)).toBe('2026-12-31')
    expect(addDays('2028-02-28', 1)).toBe('2028-02-29')
  })

  it('al sumar meses no salta de mes', () => {
    expect(addMonths('2026-01-31', 1)).toBe('2026-02-28')
    expect(addMonths('2028-01-31', 1)).toBe('2028-02-29')
    expect(addMonths('2026-12-15', 1)).toBe('2027-01-15')
    expect(addMonths('2026-01-15', -1)).toBe('2025-12-15')
    expect(addMonths('2028-02-29', 12)).toBe('2029-02-28')
  })

  it('la semana empieza el lunes', () => {
    // 1 de diciembre de 2026 es martes y el 31 es jueves.
    expect(weekdayFromMonday('2026-12-01')).toBe(1)
    expect(weekdayFromMonday('2026-12-31')).toBe(3)
    expect(fullDateName('2026-12-01')).toContain('martes')
  })

  it('la rejilla del mes tiene seis semanas seguidas desde un lunes', () => {
    const days = monthGrid(2026, 11)

    expect(days).toHaveLength(42)
    expect(days[0]).toBe('2026-11-30')
    expect(days[41]).toBe('2027-01-10')
    days.slice(1).forEach((day, index) => expect(day).toBe(addDays(days[index], 1)))
  })

  it('la rejilla de los meses extremos solo trae fechas legibles', () => {
    for (const day of [...monthGrid(1900, 0), ...monthGrid(2100, 11)]) expect(parseIso(day)).not.toBeNull()
  })

  it('ajusta una fecha al rango', () => {
    expect(clampDate('2026-01-01', '2026-06-01')).toBe('2026-06-01')
    expect(clampDate('2027-01-01', undefined, '2026-12-31')).toBe('2026-12-31')
  })
})

describe('calendarDate: escritura', () => {
  it('pone las barras solas', () => {
    expect(maskDate('1')).toBe('1')
    expect(maskDate('151')).toBe('15/1')
    expect(maskDate('15122026')).toBe('15/12/2026')
    expect(maskDate('151220269')).toBe('15/12/2026')
  })

  it('completa con cero el día y el mes al escribir la barra, pero no al borrar', () => {
    expect(maskDate('1/')).toBe('01')
    expect(maskDate('1/2/2026')).toBe('01/02/2026')
    expect(maskDate('0/12/2026', true)).toBe('01/22/026')
  })

  it('acepta pegar AAAA-MM-DD y va y vuelve sin cambiar la fecha', () => {
    expect(maskDate('2026-12-01')).toBe('01/12/2026')
    expect(isoToDisplay('2026-12-01')).toBe('01/12/2026')
    expect(displayToIso('01/12/2026')).toBe('2026-12-01')
  })
})
