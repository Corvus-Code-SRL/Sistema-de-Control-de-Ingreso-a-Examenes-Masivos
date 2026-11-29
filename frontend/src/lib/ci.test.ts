import { describe, expect, it } from 'vitest'
import { CI_INPUT_MAX_LENGTH, isValidCi, normalizeCiInput } from './ci'

describe('isValidCi', () => {
  it.each([
    '7894561', '0012345', '1', '7894561-1B', '7894561-1', '7894561B', '7894561b1', '78945A1', '1234567890-AB', '123456789012',
    ' 7894 561 ',
  ])('acepta %s', (ci) => {
    expect(isValidCi(ci)).toBe(true)
  })

  it.each([
    '', 'AB123', '7894561-1BC', '7894561-', '1234567890123', '12345678901-AB', '789#4561',
  ])('rechaza %s', (ci) => {
    expect(isValidCi(ci)).toBe(false)
  })
})

describe('normalizeCiInput', () => {
  it('quita símbolos y espacios, pone mayúsculas y conserva los ceros', () => {
    expect(normalizeCiInput(' 00 123-1b# ')).toBe('00123-1B')
  })

  it('no pasa del largo máximo del campo', () => {
    expect(normalizeCiInput('1'.repeat(30))).toHaveLength(CI_INPUT_MAX_LENGTH)
  })
})
