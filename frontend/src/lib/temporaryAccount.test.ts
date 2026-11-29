import { describe, expect, it } from 'vitest'
import {
  formatTemporaryExpiry,
  TEMPORARY_ACCOUNT_STATE,
  TEMPORARY_ACCOUNT_STATE_LABEL,
} from './temporaryAccount'

describe('formatTemporaryExpiry', () => {
  it('muestra el vencimiento en hora de La Paz, sin importar la zona del navegador', () => {
    expect(formatTemporaryExpiry('2026-12-01T23:59:59-04:00')).toBe('01/12/2026, 23:59')
    expect(formatTemporaryExpiry('2026-12-02T03:59:59Z')).toBe('01/12/2026, 23:59')
  })
})

describe('estados de la cuenta temporal', () => {
  it('tienen los textos exactos de la interfaz', () => {
    expect(TEMPORARY_ACCOUNT_STATE_LABEL[TEMPORARY_ACCOUNT_STATE.ACTIVE]).toBe('Activo')
    expect(TEMPORARY_ACCOUNT_STATE_LABEL[TEMPORARY_ACCOUNT_STATE.EXPIRED]).toBe('Vencido')
    expect(TEMPORARY_ACCOUNT_STATE_LABEL[TEMPORARY_ACCOUNT_STATE.DEACTIVATED]).toBe('Desactivado')
  })
})
