import { describe, expect, it } from 'vitest'
import { ADMIN_ID, makeAccount, teacher, temporaryAssistant } from '@/test/userFixtures'
import { canChangeStatus, parseStatusFilter, statusChangeTexts } from './accountStatus'

describe('parseStatusFilter', () => {
  it('acepta solo ACTIVO e INACTIVO', () => {
    expect(parseStatusFilter('ACTIVO')).toBe('ACTIVO')
    expect(parseStatusFilter('INACTIVO')).toBe('INACTIVO')
    expect(parseStatusFilter('activo')).toBeNull()
    expect(parseStatusFilter('todos')).toBeNull()
    expect(parseStatusFilter(null)).toBeNull()
  })
})

describe('canChangeStatus', () => {
  it('permite cambiar el estado de otra cuenta, con o sin rol', () => {
    expect(canChangeStatus(teacher, ADMIN_ID)).toBe(true)
    expect(canChangeStatus(makeAccount(), ADMIN_ID)).toBe(true)
  })

  it('excluye la cuenta propia y las de auxiliar temporal', () => {
    expect(canChangeStatus(makeAccount({ id_usuario: ADMIN_ID }), ADMIN_ID)).toBe(false)
    expect(canChangeStatus(temporaryAssistant, ADMIN_ID)).toBe(false)
  })
})

describe('statusChangeTexts', () => {
  it('una cuenta activa se deshabilita y una deshabilitada se habilita', () => {
    expect(statusChangeTexts(teacher, 'Pablo').confirmLabel).toBe('Deshabilitar cuenta')
    expect(statusChangeTexts({ ...teacher, estado: 'INACTIVO' }, 'Pablo').confirmLabel).toBe('Habilitar cuenta')
  })
})
