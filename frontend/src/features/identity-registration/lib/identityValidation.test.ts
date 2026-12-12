import { describe, expect, it } from 'vitest'
import { canonicalCi, formatFileSize, MESSAGES, validateCi, validateForm, validatePhoto } from './identityValidation'

function file(name: string, type: string, size: number): File {
  const result = new File(['x'], name, { type })
  Object.defineProperty(result, 'size', { value: size })

  return result
}

describe('validateCi', () => {
  it('acepta número solo y con complemento, y limpia espacios y guiones', () => {
    expect(validateCi('7894561', '')).toEqual({})
    expect(validateCi(' 789 4561 ', '-1b')).toEqual({})
    expect(validateCi('1234567890', 'AB')).toEqual({})
  })

  it('exige el número', () => {
    expect(validateCi('  ', '1B')).toEqual({ ci_numero: MESSAGES.ciRequired })
  })

  it('el número solo lleva dígitos', () => {
    expect(validateCi('78A4561', '')).toEqual({ ci_numero: MESSAGES.ciDigits })
  })

  it('el complemento tiene a lo sumo 2 letras o números', () => {
    expect(validateCi('7894561', '1BC')).toEqual({ ci_complemento: MESSAGES.complement })
    expect(validateCi('7894561', '1#')).toEqual({ ci_complemento: MESSAGES.complement })
  })

  it('número y complemento suman a lo sumo 12', () => {
    expect(validateCi('78945612345', 'AB')).toEqual({ ci_numero: MESSAGES.ciTooLong })
  })
})

describe('validatePhoto', () => {
  it('exige una foto JPG o PNG de hasta 9 MB', () => {
    expect(validatePhoto(null)).toBe(MESSAGES.photoRequired)
    expect(validatePhoto(file('a.gif', 'image/gif', 1000))).toBe(MESSAGES.photoType)
    expect(validatePhoto(file('a.jpg', 'image/jpeg', 9 * 1024 * 1024 + 1))).toBe(MESSAGES.photoSize)
    expect(validatePhoto(file('a.jpg', 'image/jpeg', 9 * 1024 * 1024))).toBeNull()
    expect(MESSAGES.photoSize).toBe('La foto supera 9 MB.')
    expect(validatePhoto(file('a.png', 'image/png', 1000))).toBeNull()
  })
})

describe('validateForm', () => {
  it('junta los errores de todos los campos', () => {
    expect(validateForm({ confirmed: false, ciNumero: '', ciComplemento: '', foto: null })).toEqual({
      confirmacion: MESSAGES.confirmacion,
      ci_numero: MESSAGES.ciRequired,
      foto: MESSAGES.photoRequired,
    })
  })
})

describe('formatFileSize', () => {
  it('muestra MB con un decimal y KB para archivos chicos', () => {
    expect(formatFileSize(1.8 * 1024 * 1024)).toBe('1,8 MB')
    expect(formatFileSize(20 * 1024)).toBe('20 KB')
  })
})

describe('canonicalCi', () => {
  it('une número y complemento con guion, como el servidor', () => {
    expect(canonicalCi(' 789 4561', '1b')).toBe('7894561-1B')
    expect(canonicalCi('7894561', '')).toBe('7894561')
  })
})
