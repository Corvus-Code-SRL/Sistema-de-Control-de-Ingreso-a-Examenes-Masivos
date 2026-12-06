import { act, fireEvent, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { renderWithRouter } from '@/test/render'
import type { ExamTimer } from '../services/examTimerService'
import type { OfficialExamSchedule } from '../types/exams.types'
import { saveChosenExam } from '../utils/timerPreferences'
import { ExamTimerAlerts } from './ExamTimerAlerts'
import { ExamTimerCard } from './ExamTimerCard'

const state = vi.hoisted(() => ({
  timers: [] as unknown[],
  schedules: [] as unknown[],
  play: vi.fn(),
  clock: { serverNowMs: 0, sampledMonoMs: 0 },
}))

vi.mock('../hooks/useExamTimers', () => ({ useExamTimers: () => ({ timers: state.timers, clock: state.clock }) }))
vi.mock('../hooks/useExamSchedules', () => ({ useOfficialExamSchedules: () => state.schedules }))
vi.mock('../hooks/useExamScheduleAudio', () => ({ useExamScheduleAudio: () => ({ play: state.play }) }))

const now = '2026-11-17T18:20:00Z'
const timer: ExamTimer = {
  id_examen: 7, nombre_examen: 'Álgebra', estado: 'EN_CURSO', fecha: '2026-11-17', hora_inicio: '14:00',
  hora_fin: '16:00', duracion: 120, fin_permitido_en: '2026-11-17T20:00:00Z',
  cronometro_iniciado_en: now, cronometro_vence_en: '2026-11-17T18:20:05Z',
}
const later: ExamTimer = { ...timer, id_examen: 9, nombre_examen: 'Física', cronometro_vence_en: '2026-11-17T18:40:00Z' }

async function advance(ms: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(ms) })
}

function mount(route = '/materias', card = true) {
  return renderWithRouter(
    <>
      {card && <ExamTimerCard />}
      <ExamTimerAlerts sessionScope="docente-1" />
    </>,
    { route },
  )
}

const shownName = () => screen.getByRole('timer').getAttribute('aria-label')

describe('HU-038: tarjeta y aviso del cronómetro', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'performance', 'Date'] })
    vi.setSystemTime(new Date(now))
    state.clock = { serverNowMs: Date.parse(now), sampledMonoMs: performance.now() }
    state.timers = [timer]
    state.schedules = []
    state.play.mockClear()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
    localStorage.clear()
    sessionStorage.clear()
  })

  it('muestra solo el nombre y el tiempo, sin selector, estado ni enlaces', () => {
    state.timers = [later]
    mount()
    const card = screen.getByRole('complementary', { name: 'Cronómetro del examen' })
    expect(card).toHaveTextContent('Física00:20:00')
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
    expect(screen.queryByRole('link')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Quitar el cronómetro agotado' })).not.toBeInTheDocument()
  })

  it('pone el nombre arriba, completo en su ayuda, y el tiempo debajo', () => {
    state.timers = [later]
    mount()
    const name = screen.getByText('Física')
    const clock = screen.getByRole('timer')
    expect(name).toHaveAttribute('title', 'Física')
    expect(name).toHaveClass('truncate')
    expect(name.parentElement).not.toContainElement(clock)
    expect(name.compareDocumentPosition(clock)).toBe(Node.DOCUMENT_POSITION_FOLLOWING)
  })

  it.each(['expanded', 'collapsed'])('flota abajo a la derecha también en el celular (%s)', (mode) => {
    const { container } = mount()
    if (mode === 'collapsed') fireEvent.click(screen.getByRole('button', { name: 'Ocultar cronómetro' }))
    const frame = container.querySelector('[data-exam-timer]')
    expect(frame?.className).toContain('right-[max(0.75rem,env(safe-area-inset-right))]')
    expect(frame?.className).toContain('bottom-[calc(var(--bottom-bar-offset,0px)+max(0.75rem,env(safe-area-inset-bottom)))]')
    expect(frame?.className).not.toMatch(/(^|\s)(lg:)?left-/)
  })

  it('plegada deja solo el reloj y marca al marco cuánto espacio reservar', () => {
    const { container } = mount()
    const state = () => container.querySelector('[data-exam-timer]')?.getAttribute('data-exam-timer')
    expect(state()).toBe('expanded')
    fireEvent.click(screen.getByRole('button', { name: 'Ocultar cronómetro' }))
    expect(state()).toBe('collapsed')
    const button = screen.getByRole('button', { name: 'Mostrar cronómetro' })
    expect(screen.getAllByRole('button')).toEqual([button])
    expect(button).toHaveAttribute('title', 'Mostrar cronómetro')
    expect(button).toHaveTextContent('')
    expect(button.querySelectorAll('svg')).toHaveLength(1)
    expect(screen.queryByRole('complementary')).not.toBeInTheDocument()
  })

  it.each([
    ['00:10:01', '2026-11-17T18:30:01Z', false],
    ['00:10:00', '2026-11-17T18:30:00Z', true],
  ])('con %s usa el color de aviso solo en los últimos diez minutos', (shown, ends, warns) => {
    state.timers = [{ ...timer, cronometro_vence_en: ends }]
    mount()
    const clock = screen.getByRole('timer')
    expect(clock).toHaveTextContent(shown)
    expect(clock.classList.contains('text-warn-fg')).toBe(warns)
    fireEvent.click(screen.getByRole('button', { name: 'Ocultar cronómetro' }))
    expect(screen.getByRole('button', { name: 'Mostrar cronómetro' }).classList.contains('text-warn-fg')).toBe(warns)
  })

  it.each([
    ['el examen de la ruta', '/examenes/9/control-ingreso', 7, 'Física'],
    ['el de ?examen=', '/retrasos?examen=9', 7, 'Física'],
    ['el último elegido', '/materias', 9, 'Física'],
    ['el que vence antes', '/materias', 99, 'Álgebra'],
  ])('con varios cronómetros muestra %s', (_, route, chosen, name) => {
    state.timers = [later, timer]
    saveChosenExam(chosen)
    mount(route)
    expect(shownName()).toBe(`Tiempo restante de ${name}`)
  })

  it('se pliega, lo recuerda al volver y se recupera', () => {
    const first = mount()
    fireEvent.click(screen.getByRole('button', { name: 'Ocultar cronómetro' }))
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
    first.unmount()

    mount()
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar cronómetro' }))
    expect(screen.getByRole('timer')).toHaveTextContent('00:00:05')
  })

  it('al llegar a cero suena una sola vez, anuncia «Tiempo agotado» y la X solo lo oculta aquí', async () => {
    const fetch = vi.spyOn(globalThis, 'fetch')
    const first = mount()
    await advance(5_000)
    expect(screen.getByRole('timer')).toHaveTextContent('00:00:00')
    expect(screen.getByRole('status')).toHaveTextContent('Tiempo agotado')
    expect(state.play).toHaveBeenCalledTimes(1)

    fireEvent.click(screen.getByRole('button', { name: 'Quitar el cronómetro agotado' }))
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
    first.unmount()
    mount()
    await advance(1_000)
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
    expect(state.play).toHaveBeenCalledTimes(1)
    expect(fetch).not.toHaveBeenCalled()
  })

  it('un ajuste del tiempo vuelve a mostrar la tarjeta que se había quitado', async () => {
    const view = mount()
    await advance(5_000)
    fireEvent.click(screen.getByRole('button', { name: 'Quitar el cronómetro agotado' }))
    view.unmount()
    state.timers = [{ ...timer, cronometro_vence_en: '2026-11-17T18:30:00Z' }]
    mount()
    expect(screen.getByRole('timer')).toHaveTextContent('00:09:55')
  })

  it('suena también sin la tarjeta en pantalla', async () => {
    mount('/examenes/control', false)
    await advance(5_000)
    expect(state.play).toHaveBeenCalledTimes(1)
  })

  it('si coincide con el aviso oficial de horario, deja sonar solo el oficial', async () => {
    state.schedules = [{
      id_examen: 7, estado: 'EN_CURSO', fin_efectivo_en: timer.cronometro_vence_en,
    } as OfficialExamSchedule]
    mount()
    await advance(5_000)
    expect(state.play).not.toHaveBeenCalled()
    expect(screen.getByRole('status')).toHaveTextContent('Tiempo agotado')
  })

  it('no suena por un vencimiento antiguo', async () => {
    state.timers = [{ ...timer, cronometro_vence_en: '2026-11-17T18:00:00Z' }]
    mount()
    await advance(5_000)
    expect(state.play).not.toHaveBeenCalled()
  })

  it('sigue funcionando si el almacenamiento del navegador falla', async () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('bloqueado') })
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('bloqueado') })
    mount()
    fireEvent.click(screen.getByRole('button', { name: 'Ocultar cronómetro' }))
    fireEvent.click(screen.getByRole('button', { name: 'Mostrar cronómetro' }))
    await advance(5_000)
    fireEvent.click(screen.getByRole('button', { name: 'Quitar el cronómetro agotado' }))
    expect(screen.queryByRole('timer')).not.toBeInTheDocument()
    expect(state.play).toHaveBeenCalledTimes(1)
  })
})
