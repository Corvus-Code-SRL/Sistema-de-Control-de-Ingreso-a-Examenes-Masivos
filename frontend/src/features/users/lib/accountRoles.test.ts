import { describe, expect, it } from 'vitest'
import { guestTeacher, makeAccount, roles, teacher, temporaryAssistant } from '@/test/userFixtures'
import {
  GUEST_ROLE_LOCKED_MESSAGE,
  isGuestAccount,
  isTemporaryAccount,
  roleLockedMessage,
  rolesAllowedFor,
  TEMPORARY_ROLE_LOCKED_MESSAGE,
} from './accountRoles'

const names = (list: { nombre_rol: string }[]) => list.map((role) => role.nombre_rol)

describe('rolesAllowedFor', () => {
  it('una cuenta de docente invitado solo admite el rol Invitado', () => {
    expect(names(rolesAllowedFor(roles, guestTeacher))).toEqual(['Invitado'])
  })

  it('una cuenta con código SIS nunca admite el rol Invitado', () => {
    expect(names(rolesAllowedFor(roles, teacher))).toEqual(['Administrador', 'Docente', 'Auxiliar'])
    expect(names(rolesAllowedFor(roles, makeAccount()))).not.toContain('Invitado')
  })
})

describe('cuentas de auxiliar temporal', () => {
  it('no admiten ningún rol: el rol lo fija el sistema', () => {
    expect(rolesAllowedFor(roles, temporaryAssistant)).toEqual([])
  })

  it('se reconocen por lo que informa el servidor y, sin eso, por el prefijo TMP', () => {
    expect(isTemporaryAccount({ cod_sis: '10452', es_temporal: true })).toBe(true)
    expect(isTemporaryAccount({ cod_sis: 'TMP4821', es_temporal: false })).toBe(false)
    expect(isTemporaryAccount({ cod_sis: 'TMP4821' })).toBe(true)
    expect(isTemporaryAccount({ cod_sis: '10452' })).toBe(false)
  })

  it('el aviso de bloqueo depende del tipo de cuenta', () => {
    expect(roleLockedMessage(temporaryAssistant)).toBe(TEMPORARY_ROLE_LOCKED_MESSAGE)
    expect(roleLockedMessage(guestTeacher)).toBe(GUEST_ROLE_LOCKED_MESSAGE)
    expect(roleLockedMessage(teacher)).toBeNull()
  })
})

describe('isGuestAccount', () => {
  it('prefiere lo que informa el servidor y, sin eso, el prefijo INV', () => {
    expect(isGuestAccount({ cod_sis: '10452', es_invitado: true })).toBe(true)
    expect(isGuestAccount({ cod_sis: 'INV4821', es_invitado: false })).toBe(false)
    expect(isGuestAccount({ cod_sis: 'INV4821' })).toBe(true)
    expect(isGuestAccount({ cod_sis: '10452' })).toBe(false)
  })
})
