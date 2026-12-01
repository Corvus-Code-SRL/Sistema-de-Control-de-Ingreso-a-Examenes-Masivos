import { describe, expect, it } from 'vitest'
import { formatFileSize, initialsOf } from './format'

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
