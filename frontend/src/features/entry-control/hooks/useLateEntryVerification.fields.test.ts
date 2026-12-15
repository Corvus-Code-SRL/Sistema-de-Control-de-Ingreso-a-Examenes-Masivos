import { act, renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { makeLateEntryRequest, makeLateEntryVerification } from '@/test/lateEntryFixtures'
import { lateEntryService } from '../services/lateEntryService'
import type { StudentMatch } from '../types/entry-control.types'
import { useLateEntryVerification } from './useLateEntryVerification'

const lucia: StudentMatch = { id_estudiante: 501, cod_sis: '202301903', nombre_completo: 'Lucía Fernández Rojas' }

afterEach(() => {
  vi.restoreAllMocks()
})

function mount() {
  return renderHook(() => useLateEntryVerification(7, 6, vi.fn()))
}

async function verifyWithThreeFields(hook: ReturnType<typeof mount>) {
  act(() => {
    hook.result.current.changeName(lucia.nombre_completo)
    hook.result.current.choose(lucia)
    hook.result.current.changeCi('9342145')
  })
  await act(async () => { await hook.result.current.verify() })
}

describe('useLateEntryVerification: nombre, SIS y CI', () => {
  it('conservan su valor mientras se verifica al estudiante', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const hook = mount()

    await verifyWithThreeFields(hook)

    expect(hook.result.current.result).not.toBeNull()
    expect(hook.result.current.name).toBe(lucia.nombre_completo)
    expect(hook.result.current.sis).toBe('202301903')
    expect(hook.result.current.ci).toBe('9342145')
  })

  it('«Enviar solicitud» limpia los tres campos y la tarjeta conserva el CI presentado', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'request').mockResolvedValue(makeLateEntryRequest())
    const hook = mount()

    await verifyWithThreeFields(hook)
    await act(async () => { await hook.result.current.request() })

    expect(hook.result.current.sentRequest).not.toBeNull()
    expect(hook.result.current.result).not.toBeNull()
    expect(hook.result.current.name).toBe('')
    expect(hook.result.current.sis).toBe('')
    expect(hook.result.current.ci).toBe('')
    expect(hook.result.current.presentedCi).toBe('9342145')

    act(() => hook.result.current.reset())

    expect(hook.result.current.presentedCi).toBe('')
    expect(hook.result.current.result).toBeNull()
  })

  it('si la solicitud falla, los campos se conservan para reintentar', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'request').mockRejectedValue(new Error('Sin conexión'))
    const hook = mount()

    await verifyWithThreeFields(hook)
    await act(async () => { await hook.result.current.request() })

    expect(hook.result.current.sentRequest).toBeNull()
    expect(hook.result.current.sis).toBe('202301903')
    expect(hook.result.current.ci).toBe('9342145')
    expect(hook.result.current.name).toBe(lucia.nombre_completo)
  })

  it('cancelar (reset) limpia los tres campos', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const hook = mount()

    await verifyWithThreeFields(hook)
    act(() => hook.result.current.reset())

    expect(hook.result.current.name).toBe('')
    expect(hook.result.current.sis).toBe('')
    expect(hook.result.current.ci).toBe('')
    expect(hook.result.current.result).toBeNull()
  })
})
