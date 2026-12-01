import { isValidCi as isValidCiFormat } from '@/lib/ci'

export const SIS_LENGTH = 9

export function digitsOnly(value: string, maxLength: number): string {
  return value.replace(/[^0-9]/g, '').slice(0, maxLength)
}

export function isValidSis(sis: string): boolean {
  return /^[0-9]{9}$/.test(sis)
}

/** El CI es opcional; si se escribe, debe cumplir el formato que valida el servidor. */
export function isValidCi(ci: string): boolean {
  return ci === '' || isValidCiFormat(ci)
}
