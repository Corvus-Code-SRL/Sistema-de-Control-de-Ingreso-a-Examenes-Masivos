import { act, renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { entryControlService } from '../services/entryControlService'
import type { StudentMatch, Verification } from '../types/entry-control.types'
import { useStudentVerification } from './useStudentVerification'

const lucia: StudentMatch = { id_estudiante: 7, cod_sis: '202400001', nombre_completo: 'Lucía Fernández Rojas' }

const verdict: Verification = {
  veredicto: 'AUTORIZADO',
  motivo: 'Inscrito en un grupo del examen.',
  autorizado: true,
  estudiante: {
    id_estudiante: 7,
    cod_sis: '202400001',
    ci_pendiente: false,
    nombre_completo: lucia.nombre_completo,
    carrera: null,
    foto_url: null,
  },
  grupo: { id_grupo: 1, num_grupo: '1' },
  ambiente_asignado: null,
  antecedentes: { total: 0, latest: null },
  ingreso_previo: null,
}

afterEach(() => {
  vi.restoreAllMocks()
})

function fillThreeFields(hook: ReturnType<typeof mount>) {
  act(() => {
    hook.result.current.changeName(lucia.nombre_completo)
    hook.result.current.choose(lucia)
    hook.result.current.changeCi('9342145')
  })
}

function mount() {
  return renderHook(() => useStudentVerification(5, 20, vi.fn()))
}

describe('useStudentVerification: nombre, SIS y CI', () => {
  it('conservan su valor mientras se verifica al estudiante', async () => {
    vi.spyOn(entryControlService, 'verify').mockResolvedValue(verdict)
    const hook = mount()

    fillThreeFields(hook)
    await act(async () => { await hook.result.current.verify() })

    expect(hook.result.current.result).not.toBeNull()
    expect(hook.result.current.name).toBe(lucia.nombre_completo)
    expect(hook.result.current.sis).toBe('202400001')
    expect(hook.result.current.ci).toBe('9342145')
  })

  it('«Aceptar ingreso» limpia los tres campos', async () => {
    vi.spyOn(entryControlService, 'verify').mockResolvedValue(verdict)
    vi.spyOn(entryControlService, 'confirm').mockResolvedValue(undefined)
    const hook = mount()

    fillThreeFields(hook)
    await act(async () => { await hook.result.current.verify() })
    await act(async () => { await hook.result.current.confirm() })

    expect(hook.result.current.name).toBe('')
    expect(hook.result.current.sis).toBe('')
    expect(hook.result.current.ci).toBe('')
  })

  it('cancelar (reset) limpia los tres campos', async () => {
    vi.spyOn(entryControlService, 'verify').mockResolvedValue(verdict)
    const hook = mount()

    fillThreeFields(hook)
    await act(async () => { await hook.result.current.verify() })
    act(() => hook.result.current.reset())

    expect(hook.result.current.name).toBe('')
    expect(hook.result.current.sis).toBe('')
    expect(hook.result.current.ci).toBe('')
    expect(hook.result.current.result).toBeNull()
  })
})
