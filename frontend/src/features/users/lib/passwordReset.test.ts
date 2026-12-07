import { describe, expect, it } from 'vitest'
import { ADMIN_ID, makeAccount, teacher, temporaryAssistant } from '@/test/userFixtures'
import {
  DISABLED_ACCOUNT_RESET_MESSAGE,
  OWN_ACCOUNT_RESET_MESSAGE,
  TEMPORARY_ACCOUNT_RESET_MESSAGE,
  resetPasswordButtonLabel,
  resetPasswordLockedMessage,
  resetPasswordTitle,
} from './passwordReset'

describe('resetPasswordLockedMessage', () => {
  it('permite restablecer la contraseña de otra cuenta activa, con o sin rol', () => {
    expect(resetPasswordLockedMessage(teacher, ADMIN_ID)).toBeNull()
    expect(resetPasswordLockedMessage(makeAccount(), ADMIN_ID)).toBeNull()
  })

  it('explica por qué no se puede en la cuenta propia, en un auxiliar temporal y en una deshabilitada', () => {
    expect(resetPasswordLockedMessage(makeAccount({ id_usuario: ADMIN_ID }), ADMIN_ID)).toBe(OWN_ACCOUNT_RESET_MESSAGE)
    expect(resetPasswordLockedMessage(temporaryAssistant, ADMIN_ID)).toBe(TEMPORARY_ACCOUNT_RESET_MESSAGE)
    expect(resetPasswordLockedMessage({ ...teacher, estado: 'INACTIVO' }, ADMIN_ID)).toBe(
      DISABLED_ACCOUNT_RESET_MESSAGE
    )
  })
})

describe('textos de restablecer contraseña', () => {
  it('nombran a la persona de la cuenta', () => {
    expect(resetPasswordTitle('Pablo Careaga Rojas')).toBe('¿Restablecer la contraseña de Pablo Careaga Rojas?')
    expect(resetPasswordButtonLabel('Pablo Careaga Rojas')).toBe('Restablecer contraseña de Pablo Careaga Rojas')
  })
})
