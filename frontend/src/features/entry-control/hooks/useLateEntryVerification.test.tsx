import { act, renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-client'
import { NETWORK_MESSAGES } from '@/lib/networkMessages'
import { makeLateEntryRequest, makeLateEntryVerification } from '@/test/lateEntryFixtures'
import { LATE_ENTRY_MESSAGES } from '../components/lateEntryMessages'
import { lateEntryService } from '../services/lateEntryService'
import { useLateEntryVerification } from './useLateEntryVerification'

afterEach(() => {
  vi.restoreAllMocks()
})

/** Por defecto, el docente verificando desde el ambiente de control 5. */
function mount(roomId: number | null = 5, onConflict = vi.fn()) {
  return renderHook(() => useLateEntryVerification(7, roomId, onConflict))
}

async function verifyStudent(hook: ReturnType<typeof mount>) {
  act(() => {
    hook.result.current.changeSis('2023-01903x')
    hook.result.current.changeCi('9342145')
  })
  await act(async () => { await hook.result.current.verify() })
}

describe('useLateEntryVerification', () => {
  it('exige un SIS de 9 dígitos y deja en el CI solo letras, dígitos y guion', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify')
    const hook = mount()

    act(() => hook.result.current.changeCi('12a3#'))
    expect(hook.result.current.ci).toBe('12A3')

    await act(async () => { await hook.result.current.verify() })
    expect(hook.result.current.error).toBe(LATE_ENTRY_MESSAGES.sisRequired)
    expect(verify).not.toHaveBeenCalled()
  })

  it('el auxiliar verifica y solicita desde su ambiente', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const request = vi.spyOn(lateEntryService, 'request').mockResolvedValue(makeLateEntryRequest())
    const hook = mount(6)

    await verifyStudent(hook)
    expect(verify).toHaveBeenCalledWith(7, { cod_sis: '202301903', ci: '9342145', id_ambiente: 6 })
    expect(hook.result.current.result?.autorizado).toBe(true)

    await act(async () => { await hook.result.current.request() })
    expect(request).toHaveBeenCalledWith(7, { id_estudiante: 501, id_ambiente: 6, ci: '9342145' })
    expect(hook.result.current.sentRequest?.hora_solicitud).toBe('10:12')
  })

  it('el docente verifica desde su ambiente de control y registra en el que elige', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const register = vi.spyOn(lateEntryService, 'register').mockResolvedValue({
      id_estudiante: 501, estado_ingreso: 'CON_RETRASO', hora_ingreso: '10:30', id_ambiente: 5,
    })
    const hook = mount()

    await verifyStudent(hook)
    expect(verify).toHaveBeenCalledWith(7, { cod_sis: '202301903', ci: '9342145', id_ambiente: 5 })

    await act(async () => { await hook.result.current.register(5) })
    expect(register).toHaveBeenCalledWith(7, { id_estudiante: 501, id_ambiente: 5, ci: '9342145' })
    expect(hook.result.current.notice).toBe(LATE_ENTRY_MESSAGES.registered('Lucía Fernández Rojas', '10:30'))
    expect(hook.result.current.result).toBeNull()
    expect(hook.result.current.sis).toBe('')
  })

  it('si registrar con retraso falla por red, avisa que pudo quedar guardado', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'register').mockRejectedValue(new ApiError(0, 'Sin conexión.'))
    const hook = mount()

    await verifyStudent(hook)
    await act(async () => { await hook.result.current.register(5) })

    expect(hook.result.current.error).toBe(NETWORK_MESSAGES.unconfirmedEntry)
  })

  it('no escribe si el veredicto no autoriza', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification({
      veredicto: 'CI_NO_COINCIDE', autorizado: false, motivo: 'El CI no coincide con el registrado',
    }))
    const register = vi.spyOn(lateEntryService, 'register')
    const hook = mount()

    await verifyStudent(hook)
    await act(async () => { await hook.result.current.register(5) })

    expect(register).not.toHaveBeenCalled()
  })

  it('un 409 al registrar muestra el mensaje, avisa y vuelve a verificar', async () => {
    const pending = makeLateEntryRequest()
    const verify = vi.spyOn(lateEntryService, 'verify')
      .mockResolvedValueOnce(makeLateEntryVerification())
      .mockResolvedValueOnce(makeLateEntryVerification({ solicitud_pendiente: pending }))
    vi.spyOn(lateEntryService, 'register').mockRejectedValue(
      new ApiError(409, 'Existe una solicitud pendiente para este estudiante. Autorícela o rechácela.')
    )
    const onConflict = vi.fn()
    const hook = mount(5, onConflict)

    await verifyStudent(hook)
    await act(async () => { await hook.result.current.register(5) })

    expect(hook.result.current.error).toBe('Existe una solicitud pendiente para este estudiante. Autorícela o rechácela.')
    expect(onConflict).toHaveBeenCalledTimes(1)
    expect(verify).toHaveBeenCalledTimes(2)
    expect(hook.result.current.result?.solicitud_pendiente).toEqual(pending)
  })

  it('un error que no es 409 solo muestra el mensaje', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'request').mockRejectedValue(new ApiError(422, 'Corresponde al ambiente 691A'))
    const onConflict = vi.fn()
    const hook = mount(6, onConflict)

    await verifyStudent(hook)
    await act(async () => { await hook.result.current.request() })

    expect(hook.result.current.error).toBe('Corresponde al ambiente 691A')
    expect(onConflict).not.toHaveBeenCalled()
    expect(verify).toHaveBeenCalledTimes(1)
  })

  it('el examen cerrado al verificar avisa con onConflict', async () => {
    vi.spyOn(lateEntryService, 'verify').mockRejectedValue(
      new ApiError(409, 'Solo puede registrar ingresos con retraso mientras el examen está en curso.')
    )
    const onConflict = vi.fn()
    const hook = mount(5, onConflict)

    await verifyStudent(hook)

    expect(onConflict).toHaveBeenCalledTimes(1)
    expect(hook.result.current.result).toBeNull()
  })

  it('una sugerencia completa el código SIS y deja el CI como lo escribió quien controla', () => {
    const hook = mount()
    const student = { id_estudiante: 501, cod_sis: '202301903', nombre_completo: 'Lucía Fernández Rojas' }

    act(() => hook.result.current.changeCi('9342145-1b'))
    act(() => hook.result.current.choose(student))

    expect(hook.result.current.sis).toBe('202301903')
    expect(hook.result.current.ci).toBe('9342145-1B')
  })

  it('un 429 al verificar muestra la espera, no el texto del servidor', async () => {
    vi.spyOn(lateEntryService, 'verify').mockRejectedValue(
      new ApiError(429, 'Too Many Attempts.', {}, undefined, { retryAfter: 6 })
    )
    const onConflict = vi.fn()
    const hook = mount(5, onConflict)

    await verifyStudent(hook)

    expect(hook.result.current.error).toBe(LATE_ENTRY_MESSAGES.throttled(6))
    expect(onConflict).not.toHaveBeenCalled()
  })

  it('un 429 al registrar muestra la espera y conserva el resultado', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'register').mockRejectedValue(
      new ApiError(429, 'Too Many Attempts.', {}, undefined, { retryAfter: 3 })
    )
    const hook = mount()

    await verifyStudent(hook)
    await act(async () => { await hook.result.current.register(5) })

    expect(hook.result.current.error).toBe(LATE_ENTRY_MESSAGES.throttled(3))
    expect(hook.result.current.result?.autorizado).toBe(true)
    expect(verify).toHaveBeenCalledTimes(1)
  })

  it('sin ambiente de control no verifica', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify')
    const hook = mount(null)

    await verifyStudent(hook)

    expect(hook.result.current.error).toBe(LATE_ENTRY_MESSAGES.controlRoomRequired)
    expect(verify).not.toHaveBeenCalled()
  })

  it('un resultado negativo deja el intento listo para reportar en el ambiente de control', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification({
      veredicto: 'CI_NO_COINCIDE', autorizado: false, motivo: 'El CI no coincide con el registrado',
      id_intento: 91, registrado_en: '2026-10-31T14:20:00Z', reportado: false,
    }))
    const hook = mount(6)

    await verifyStudent(hook)

    expect(hook.result.current.rejectedAttempt).toEqual({
      attemptId: 91, roomId: 6, reason: 'El CI no coincide con el registrado', reported: false,
      registeredAt: '2026-10-31T14:20:00Z', student: expect.objectContaining({ id_estudiante: 501 }),
    })

    act(() => hook.result.current.markReported(91))
    expect(hook.result.current.rejectedAttempt?.reported).toBe(true)
    expect(hook.result.current.result?.reportado).toBe(true)
  })

  it('un resultado que autoriza no deja intento', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const hook = mount()

    await verifyStudent(hook)

    expect(hook.result.current.rejectedAttempt).toBeNull()
  })

  it('rechazar registra el intento por decisión del controlador y lo devuelve para reportar', async () => {
    vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    const rejectEntry = vi.spyOn(lateEntryService, 'rejectEntry').mockResolvedValue({
      id_intento: 92, registrado: true, motivo: 'DECISION_CONTROLADOR', registrado_en: '2026-10-31T14:25:00Z',
    })
    const hook = mount()

    await verifyStudent(hook)
    let attempt: Awaited<ReturnType<typeof hook.result.current.reject>> = null
    await act(async () => { attempt = await hook.result.current.reject() })

    expect(rejectEntry).toHaveBeenCalledWith(7, {
      id_estudiante: 501, id_ambiente: 5, ci: '9342145', motivo: 'DECISION_CONTROLADOR',
    })
    expect(attempt).toEqual(hook.result.current.rejectedAttempt)
    expect(hook.result.current.rejectedAttempt).toMatchObject({
      attemptId: 92, roomId: 5, reason: 'Rechazo por decisión del controlador', reported: false,
    })
    expect(hook.result.current.result).toMatchObject({
      autorizado: false, veredicto: 'RECHAZADO_MANUAL', id_intento: 92, reportado: false,
    })
    expect(hook.result.current.notice).toBe(LATE_ENTRY_MESSAGES.attemptRejected)
  })

  it('un 409 al rechazar avisa, vuelve a verificar y no devuelve intento', async () => {
    const verify = vi.spyOn(lateEntryService, 'verify').mockResolvedValue(makeLateEntryVerification())
    vi.spyOn(lateEntryService, 'rejectEntry').mockRejectedValue(new ApiError(409, 'El estudiante ya registró su ingreso.'))
    const onConflict = vi.fn()
    const hook = mount(5, onConflict)

    await verifyStudent(hook)
    let attempt: Awaited<ReturnType<typeof hook.result.current.reject>> = null
    await act(async () => { attempt = await hook.result.current.reject() })

    expect(attempt).toBeNull()
    expect(hook.result.current.error).toBe('El estudiante ya registró su ingreso.')
    expect(onConflict).toHaveBeenCalledTimes(1)
    expect(verify).toHaveBeenCalledTimes(2)
  })
})
