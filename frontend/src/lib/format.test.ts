import { describe, expect, it } from 'vitest'
import { formatDateShort, formatDayMonth, formatFileSize, initialsFromNames, initialsOf } from './format'

describe('formatFileSize', () => {
  it.each([
    [512, '512 B'],
    [2048, '2 KB'],
    [1_258_291, '1,2 MB'],
  ])('%i bytes → %s', (bytes, expected) => {
    expect(formatFileSize(bytes)).toBe(expected)
  })
})

describe('initialsOf', () => {
  it.each([
    ['José Luis Pérez Núñez', 'JP'],
    ['Lucía Salazar Terán', 'LS'],
    ['Marcelo Quiroga Andrade', 'MQ'],
    ['Ana Pérez', 'AP'],
    ['Daniela Ferrufino', 'DF'],
    ['Ana', 'A'],
    ['', '?'],
    ['   ', '?'],
  ])('«%s» → %s', (name, initials) => {
    expect(initialsOf(name)).toBe(initials)
  })
})

describe('formatDateShort', () => {
  it.each([
    ['2026-12-10', '10/12/2026'],
    ['2026-01-05', '05/01/2026'],
    ['2026-1-5', '2026-1-5'],
    ['2026-12-10T08:00:00', '2026-12-10T08:00:00'],
    ['', ''],
  ])('«%s» → «%s»', (value, expected) => {
    expect(formatDateShort(value)).toBe(expected)
  })
})

describe('formatDayMonth', () => {
  it('devuelve día y mes sin año', () => {
    expect(formatDayMonth('2026-09-29')).toBe('29/09')
  })
})

describe('initialsFromNames', () => {
  it.each([
    ['Daniela', 'Ferrufino', 'DF'],
    ['iván', 'choque', 'IC'],
    ['Lucía', null, 'L'],
    [undefined, undefined, ''],
  ])('(%s, %s) → «%s»', (first, last, expected) => {
    expect(initialsFromNames(first, last)).toBe(expected)
  })
})
