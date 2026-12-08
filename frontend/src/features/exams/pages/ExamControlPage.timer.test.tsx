import type { ReactNode } from 'react'
import { act, fireEvent, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-client'
import { mockApiWith } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import { ExamTimerCard } from '../components/ExamTimerCard'
import { ExamSchedulesProvider } from '../hooks/useExamSchedules'
import { AssistantTimersProvider, ExamTimersProvider } from '../hooks/useExamTimers'
import { examTimerService, type ExamTimer, type ExamTimerDetail } from '../services/examTimerService'
import type { OfficialExamSchedule } from '../types/exams.types'
import { ExamControlPage } from './ExamControlPage'

const session = vi.hoisted(() => ({ role: 'Docente' }))

vi.mock('@/features/auth', async (importOriginal) => {
  const original = await importOriginal<typeof import('@/features/auth')>()
  return { ...original, useCurrentUser: () => ({ capabilities: original.capabilitiesOf(session.role) }) }
})

vi.mock('@/components/layout/AppShell', () => ({
  AppShell: ({ children }: { children: ReactNode }) => <main>{children}</main>,
}))

// Los totales tienen su propia prueba.
vi.mock('../components/ExamControlTotals', () => ({ ExamControlTotals: () => <p>Totales del ingreso</p> }))

const initialTime = '2026-11-17T18:20:00Z'
const notStarted: ExamTimer = {
  id_examen: 7, nombre_examen: 'Primer Parcial', estado: 'EN_CURSO', fecha: '2026-11-17',
  hora_inicio: '14:00', hora_fin: '16:00', duracion: 120, fin_permitido_en: '2026-11-17T16:00:00-04:00',
  cronometro_iniciado_en: null, cronometro_vence_en: null,
}
const started: ExamTimer = {
  ...notStarted, cronometro_iniciado_en: initialTime, cronometro_vence_en: '2026-11-17T18:40:00Z',
}
const official: OfficialExamSchedule = {
  id_examen: 7, nombre_examen: 'Primer Parcial', fecha: '2026-11-17', estado: 'EN_CURSO', es_creador: true,
  fin_programado_en: notStarted.fin_permitido_en, fin_efectivo_en: notStarted.fin_permitido_en,
}
const extended = { ...official, horario_ampliado: true, fin_efectivo_en: '2026-11-17T16:15:00-04:00' }

function mountPage(route = '/examenes/control?examen=7', showCard = false, audience: 'teacher' | 'assistant' = 'teacher') {
  const Timers = audience === 'teacher' ? ExamTimersProvider : AssistantTimersProvider
  return renderWithRouter(
    <ExamSchedulesProvider audience={audience}>
      <Timers><ExamControlPage />{showCard && <ExamTimerCard />}</Timers>
    </ExamSchedulesProvider>,
    { route },
  )
}

/** Cuenta las escrituras y las consultas de cronómetros, sin las del horario oficial. */
const timerReads = (calls: { url: string }[]) => calls.filter(({ url }) => url.endsWith('/cronometros')).length

function mockBackend(exams = [notStarted]) {
  const state = {
    exams, detail: notStarted, mutation: started, now: () => initialTime,
    failDetail: false, failPolling: false, officialExams: [official] as OfficialExamSchedule[],
  }
  const { calls } = mockApiWith(({ url, method }) => {
    if (url.endsWith('/api/examenes/horarios') || url.endsWith('/api/auxiliar/examenes/horario')) {
      return { body: { data: state.officialExams.map((row) => ({ ...row, hora_servidor_en: state.now() })) } }
    }
    if (url.endsWith('/examenes/cronometros')) {
      if (state.failPolling) throw new TypeError('Failed to fetch')
      return { body: { data: { examenes: state.exams, hora_servidor_en: state.now() } } }
    }
    if (url.endsWith('/7/cronometro')) {
      if (method === 'GET' && state.failDetail) throw new TypeError('Failed to fetch')
      if (method !== 'GET') state.exams = [state.mutation]
      return { body: { data: { examen: method === 'GET' ? state.detail : state.mutation, hora_servidor_en: state.now() } } }
    }
    return undefined
  })
  return { state, calls }
}

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

describe('HU-038 — Cronómetro en «Control del examen»', () => {
  afterEach(() => {
    vi.useRealTimers()
    session.role = 'Docente'
    localStorage.clear()
    sessionStorage.clear()
  })

  it('muestra un solo tiempo en pantalla y ningún enlace a otras vistas', async () => {
    const { state } = mockBackend()
    state.exams = [started]
    state.now = () => '2026-11-17T18:25:00Z'
    mountPage()
    expect(await screen.findByText('00:15:00')).toBeInTheDocument()
    expect(screen.getAllByRole('timer')).toHaveLength(1)
    expect(screen.queryByText('Tiempo cumplido')).not.toBeInTheDocument()
    expect(screen.queryByRole('link')).not.toBeInTheDocument()
  })

  it('no muestra el cronómetro a quien solo colabora', async () => {
    const { state } = mockBackend()
    state.officialExams = [{ ...official, es_creador: false }]
    mountPage()
    expect(await screen.findByRole('heading', { name: 'Primer Parcial' })).toBeInTheDocument()
    expect(screen.getByText('Totales del ingreso')).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Cronómetro' })).not.toBeInTheDocument()
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
  })

  it('el Invitado dueño opera su cronómetro', async () => {
    session.role = 'Invitado'
    mockBackend()
    mountPage()
    expect(await screen.findByRole('button', { name: 'Iniciar cronómetro' })).toBeInTheDocument()
  })

  it.each(['Auxiliar', 'Auxiliar temporal'])('el %s ve el mismo contador, de solo lectura', async (role) => {
    session.role = role
    const { state, calls } = mockBackend()
    state.officialExams = [{
      ...official, es_creador: false, cronometro_iniciado_en: started.cronometro_iniciado_en,
      cronometro_vence_en: started.cronometro_vence_en,
    }]
    state.now = () => '2026-11-17T18:25:00Z'
    mountPage(undefined, false, 'assistant')
    expect(await screen.findByText('00:15:00')).toBeInTheDocument()
    expect(screen.queryByRole('spinbutton')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /cronómetro|Ajustar|Terminar|Ampliar/ })).not.toBeInTheDocument()
    expect(calls.every(({ url }) => url.endsWith('/auxiliar/examenes/horario'))).toBe(true)
  })

  it('solo ofrece exámenes en curso y normaliza el enlace anterior ?exam=', async () => {
    const { state } = mockBackend()
    state.officialExams = [official, { ...official, id_examen: 8, nombre_examen: 'Futuro', estado: 'PROGRAMADO' }]
    mountPage('/examenes/control?exam=7')
    const user = userEvent.setup()
    await user.click(await screen.findByRole('combobox', { name: 'Examen' }))
    expect(screen.getAllByRole('option')).toHaveLength(1)
    expect(localStorage.getItem('sciem-timer/chosen')).toBe('7')
  })

  it('persiste los minutos seleccionados una sola vez pese a clics repetidos', async () => {
    const { calls } = mockBackend()
    let resolve!: (detail: ExamTimerDetail) => void
    vi.spyOn(examTimerService, 'get').mockReturnValueOnce(new Promise((complete) => { resolve = complete }))
    mountPage()
    const start = await screen.findByRole('button', { name: 'Iniciar cronómetro' })
    fireEvent.change(screen.getByRole('spinbutton', { name: 'Minutos concedidos' }), { target: { value: '20' } })

    act(() => { fireEvent.click(start); fireEvent.click(start) })
    expect(start).toBeDisabled()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
    await act(async () => { resolve({ examen: notStarted, hora_servidor_en: initialTime }) })

    expect(calls.filter(({ method }) => method === 'POST').map(({ body }) => body)).toEqual([{ minutos: 20 }])
    expect(screen.getByRole('timer')).toHaveTextContent('00:20:00')
    expect(screen.queryByRole('button', { name: 'Iniciar cronómetro' })).not.toBeInTheDocument()
  })

  it('propone como minutos los que quedan hasta el límite si la duración completa no cabe', async () => {
    mockBackend()
    mountPage()
    // Son las 14:20 y el límite es 16:00: quedan menos de 100 minutos (el reloj avanza unos ms) de los 120 previstos.
    const field = await screen.findByRole('spinbutton', { name: 'Minutos concedidos' })
    await vi.waitFor(() => expect(Number((field as HTMLInputElement).value)).toBeLessThanOrEqual(100))
    expect(Number((field as HTMLInputElement).value)).toBeGreaterThanOrEqual(99)
  })

  it('muestra el 422 de minutos sin ofrecer reducir el tiempo', async () => {
    const { calls } = mockBackend()
    vi.spyOn(examTimerService, 'start').mockRejectedValueOnce(new ApiError(422, 'Validación fallida', {
      minutos: ['El tiempo solicitado excede el límite disponible'],
    }))
    mountPage()
    await userEvent.setup().click(await screen.findByRole('button', { name: 'Iniciar cronómetro' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('El tiempo solicitado excede el límite disponible')
    expect(screen.queryByRole('button', { name: 'Iniciar con el tiempo disponible' })).not.toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it.each(['PROGRAMADO', 'FINALIZADO', 'CANCELADO'] as const)('rechaza un inicio si el detalle vuelve %s', async (estado) => {
    const { state, calls } = mockBackend()
    state.detail = { ...notStarted, estado }
    mountPage()
    await userEvent.setup().click(await screen.findByRole('button', { name: 'Iniciar cronómetro' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('El examen ya no está disponible')
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('rechaza el inicio al alcanzar el fin programado', async () => {
    const { state, calls } = mockBackend()
    state.now = () => '2026-11-17T20:00:00Z'
    mountPage()
    expect(await screen.findByRole('button', { name: 'Iniciar cronómetro' })).toBeDisabled()
    expect(screen.getByRole('spinbutton')).toBeDisabled()
    expect(screen.getByText(/La hora final permitida ya pasó/)).toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('permite reintentar una consulta de inicio que falló', async () => {
    const { state, calls } = mockBackend()
    state.failDetail = true
    mountPage()
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name: 'Iniciar cronómetro' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Intente nuevamente')
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
    state.failDetail = false
    state.detail = started
    state.exams = [started]
    await user.click(screen.getByRole('button', { name: 'Iniciar cronómetro' }))
    expect(screen.getByRole('timer')).toHaveTextContent('00:20:00')
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('recupera la cuenta del servidor en un montaje nuevo y deja visible el tiempo agotado', async () => {
    const { state, calls } = mockBackend()
    state.exams = [started]
    state.now = () => '2026-11-17T18:25:00Z'
    const first = mountPage()
    expect(await screen.findByText('00:15:00')).toBeInTheDocument()
    first.unmount()

    state.now = () => '2026-11-17T18:40:00Z'
    mountPage()
    expect(await screen.findByText('Tiempo agotado')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Iniciar cronómetro' })).not.toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('suma minutos con PUT y muestra el vencimiento persistido por el servidor', async () => {
    const { state, calls } = mockBackend()
    state.exams = [started]
    state.now = () => '2026-11-17T18:25:00Z'
    state.mutation = { ...started, cronometro_vence_en: '2026-11-17T18:50:00Z' }
    mountPage()
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name: 'Ajustar tiempo' }))
    expect(screen.getByRole('spinbutton', { name: 'Minutos a sumar o restar' })).toHaveValue(5)
    fireEvent.change(screen.getByRole('spinbutton', { name: 'Minutos a sumar o restar' }), { target: { value: '10' } })
    await user.click(screen.getByRole('button', { name: 'Sumar minutos' }))
    expect(calls.filter(({ method }) => method === 'PUT').map(({ body }) => body)).toEqual([{ ajuste_minutos: 10 }])
    expect(screen.getByRole('timer')).toHaveTextContent('00:25:00')
  })

  it('resta minutos enviando un ajuste negativo', async () => {
    const { state, calls } = mockBackend([started])
    state.now = () => '2026-11-17T18:25:00Z'
    state.mutation = { ...started, cronometro_vence_en: '2026-11-17T18:35:00Z' }
    mountPage()
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name: 'Ajustar tiempo' }))
    await user.click(screen.getByRole('button', { name: 'Restar minutos' }))
    expect(calls.filter(({ method }) => method === 'PUT').map(({ body }) => body)).toEqual([{ ajuste_minutos: -5 }])
    expect(screen.getByRole('timer')).toHaveTextContent('00:10:00')
  })

  it('al llegar al tope oficial no deja sumar y sugiere «Ampliar horario»', async () => {
    const atCap = { ...started, cronometro_vence_en: '2026-11-17T20:00:00Z' }
    const { state, calls } = mockBackend([atCap])
    state.now = () => '2026-11-17T18:25:00Z'
    mountPage()
    await userEvent.setup().click(await screen.findByRole('button', { name: 'Ajustar tiempo' }))
    expect(screen.getByRole('button', { name: 'Sumar minutos' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Restar minutos' })).toBeEnabled()
    expect(screen.getByText(/use «Ampliar horario»/)).toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('muestra el rechazo del servidor al ajustar', async () => {
    mockBackend([started])
    vi.spyOn(examTimerService, 'adjust').mockRejectedValueOnce(new ApiError(409, 'No cabe', {}))
    mountPage()
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name: 'Ajustar tiempo' }))
    await user.click(screen.getByRole('button', { name: 'Sumar minutos' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('No cabe')
  })

  it('permite ajustar una cuenta agotada antes del límite del examen', async () => {
    const { state, calls } = mockBackend([started])
    state.now = () => '2026-11-17T18:41:00Z'
    state.mutation = { ...started, cronometro_vence_en: '2026-11-17T18:50:00Z' }
    mountPage()
    const user = userEvent.setup()
    expect(await screen.findByText('Tiempo agotado')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Ajustar tiempo' }))
    fireEvent.change(screen.getByRole('spinbutton'), { target: { value: '30' } })
    await user.click(screen.getByRole('button', { name: 'Sumar minutos' }))
    expect(calls.filter(({ method }) => method === 'PUT').map(({ body }) => body)).toEqual([{ ajuste_minutos: 30 }])
    expect(screen.getByRole('timer')).toHaveTextContent('00:09:00')
  })

  it('cancela un ajuste sin cambiar la cuenta en curso', async () => {
    const { calls } = mockBackend([started])
    mountPage()
    const user = userEvent.setup()
    await user.click(await screen.findByRole('button', { name: 'Ajustar tiempo' }))
    fireEvent.change(screen.getByRole('spinbutton'), { target: { value: '40' } })
    await user.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.getByRole('timer')).toHaveTextContent('00:20:00')
    expect(screen.queryByRole('spinbutton')).not.toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('tras ampliar desde cualquier dispositivo, una cuenta agotada recupera el ajuste sin sumar minutos', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(new Date('2026-11-17T20:00:00Z'))
    const finished = { ...started, cronometro_vence_en: '2026-11-17T20:00:00Z' }
    const { state, calls } = mockBackend([finished])
    state.now = () => new Date().toISOString()
    mountPage()
    await advance(0)
    expect(screen.queryByRole('button', { name: 'Ajustar tiempo' })).not.toBeInTheDocument()
    await advance(60_000)
    expect(timerReads(calls)).toBe(1)

    state.officialExams = [extended]
    state.exams = [{ ...finished, fin_permitido_en: extended.fin_efectivo_en }]
    await advance(15_000)
    // El turno pedido al cambiar el horario oficial corre en el siguiente tic del reloj.
    await advance(1)
    expect(timerReads(calls)).toBe(2)
    expect(screen.getByRole('timer')).toHaveTextContent('00:00:00')
    fireEvent.click(screen.getByRole('button', { name: 'Ajustar tiempo' }))
    expect(screen.getByText(/El límite oficial es.*16:15/)).toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it.each([
    ['FINALIZADO', 'MANUAL', initialTime],
    ['FINALIZADO', 'AUTOMATICO', '2026-11-17T18:45:00Z'],
    ['CANCELADO', null, initialTime],
  ] as const)('retira el cronómetro con el estado oficial %s (%s), sin otra lectura de cronómetros',
    async (estado, tipo_cierre, now) => {
      vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
      vi.setSystemTime(new Date(now))
      const { state, calls } = mockBackend([started])
      state.now = () => new Date().toISOString()
      mountPage(undefined, true)
      await advance(0)
      expect(screen.getByRole('complementary', { name: 'Cronómetro del examen' })).toBeInTheDocument()

      state.officialExams = [{ ...official, estado, tipo_cierre }]
      await advance(3_000)
      expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
      expect(screen.queryByRole('timer')).not.toBeInTheDocument()
      expect(screen.queryByRole('complementary', { name: 'Cronómetro del examen' })).not.toBeInTheDocument()
      expect(calls.filter(({ url }) => url.endsWith('/cronometros'))).toHaveLength(1)
    })

  it('una lectura y un ajuste tardíos no restauran un cronómetro tras el cierre oficial', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(new Date(initialTime))
    const { state } = mockBackend([started])
    state.now = () => new Date().toISOString()
    mountPage(undefined, true)
    await advance(0)
    let answerRead!: (response: Awaited<ReturnType<typeof examTimerService.list>>) => void
    let answerSave!: (response: ExamTimerDetail) => void
    vi.spyOn(examTimerService, 'list').mockImplementationOnce(() => new Promise((resolve) => { answerRead = resolve }))
    vi.spyOn(examTimerService, 'adjust').mockImplementationOnce(() => new Promise((resolve) => { answerSave = resolve }))
    fireEvent(window, new Event('focus'))
    await advance(0)
    fireEvent.click(screen.getByRole('button', { name: 'Ajustar tiempo' }))
    fireEvent.click(screen.getByRole('button', { name: 'Sumar minutos' }))

    state.officialExams = [{ ...official, estado: 'FINALIZADO' }]
    await advance(3_000)
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
    await act(async () => {
      answerSave({ examen: started, hora_servidor_en: initialTime })
      answerRead({ examenes: [started], hora_servidor_en: initialTime })
    })
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
    expect(screen.queryByRole('complementary', { name: 'Cronómetro del examen' })).not.toBeInTheDocument()
  })

  it('bloquea un ajuste abierto cuando se alcanza la hora final permitida', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    const { state, calls } = mockBackend([started])
    state.now = () => '2026-11-17T19:59:59Z'
    mountPage()
    await advance(0)
    fireEvent.click(screen.getByRole('button', { name: 'Ajustar tiempo' }))
    await advance(1_000)
    expect(screen.getByRole('spinbutton')).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Sumar minutos' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Restar minutos' })).toBeDisabled()
    expect(screen.getByText(/La hora final permitida ya pasó/)).toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('avisa a los diez minutos y llega a cero sin consultar por segundo ni escribir', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(Date.parse('2026-11-17T18:29:59Z'))
    const { state, calls } = mockBackend()
    state.exams = [started]
    state.now = () => new Date().toISOString()
    mountPage()
    await advance(0)
    expect(screen.getByRole('timer')).toHaveTextContent('00:10:01')
    await advance(1_000)
    expect(screen.getByText('Quedan 10 minutos o menos.')).toBeInTheDocument()
    expect(timerReads(calls)).toBe(1)

    await advance(600_000)
    expect(screen.getByRole('timer')).toHaveTextContent('00:00:00')
    expect(screen.getByRole('status')).toHaveTextContent('Tiempo agotado')
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('conserva la cuenta cuando falla el sondeo y la retira al confirmarse el cierre externo', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(Date.parse(initialTime))
    const { state } = mockBackend()
    state.exams = [started]
    state.now = () => new Date().toISOString()
    mountPage()
    await advance(0)

    state.failPolling = true
    await advance(15_000)
    expect(screen.getByRole('alert')).toHaveTextContent('Se reintentará automáticamente')
    expect(screen.getByRole('timer')).toHaveTextContent('00:19:45')

    state.failPolling = false
    state.exams = []
    state.officialExams = []
    await advance(15_000)
    await advance(1)
    expect(screen.getByText('No tiene exámenes en curso')).toBeInTheDocument()
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
  })

  it.each([
    ['FINALIZADO', notStarted], ['CANCELADO', notStarted],
    ['FINALIZADO', started], ['CANCELADO', started],
  ] as const)('retira un examen %s del selector y de la tarjeta al sondear', async (estado, initial) => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
    vi.setSystemTime(Date.parse(initialTime))
    const { state, calls } = mockBackend([initial])
    state.now = () => new Date().toISOString()
    mountPage(undefined, true)
    await advance(0)

    expect(screen.getByRole('combobox', { name: 'Examen' })).toBeInTheDocument()
    const card = screen.queryByRole('complementary', { name: 'Cronómetro del examen' })
    if (initial.cronometro_iniciado_en === null) expect(card).not.toBeInTheDocument()
    else expect(card).toBeInTheDocument()

    // Una vez terminal, el servidor ya no devuelve el examen dentro del listado en curso.
    state.detail = { ...initial, estado }
    state.exams = []
    state.officialExams = []
    if (initial.cronometro_iniciado_en === null) fireEvent.focus(window)
    await advance(15_000)
    await advance(1)

    expect(screen.getByText('No tiene exámenes en curso')).toBeInTheDocument()
    expect(screen.queryByRole('combobox', { name: 'Examen' })).not.toBeInTheDocument()
    expect(screen.queryByRole('complementary', { name: 'Cronómetro del examen' })).not.toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })
})
