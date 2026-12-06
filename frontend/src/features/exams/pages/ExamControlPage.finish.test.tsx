import type { ReactNode } from 'react'
import { act, fireEvent, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { Link, Route, Routes } from 'react-router-dom'
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { mockApiWith } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import { ExamScheduleNotices } from '../components/ExamScheduleNotices'
import { ExamSchedulesProvider } from '../hooks/useExamSchedules'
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

// Los totales y el cronómetro de la vista tienen sus propias pruebas; aquí solo se comprueba HU-047.
vi.mock('../components/ExamControlTotals', () => ({ ExamControlTotals: () => null }))
vi.mock('../components/ExamTimerPanel', () => ({ ExamTimerPanel: () => null }))

const path = '/examenes/control'
const exam: OfficialExamSchedule = {
  id_examen: 8, nombre_examen: 'Parcial de Álgebra', estado: 'EN_CURSO', fecha: '2026-10-29',
  inicio_programado: '2026-10-29T13:00:00Z', fin_programado_en: '2026-10-29T15:00:00Z',
  fin_efectivo_en: '2026-10-29T15:00:00Z', plazo_cierre_automatico_en: '2026-10-29T15:10:00Z',
  horario_ampliado: false, hora_servidor_en: '2026-10-29T14:58:00Z', es_creador: true,
  opciones_ampliacion: [10, 15, 20, 30],
  materia: { id_materia: 42, nombre: 'Álgebra Lineal', codigo: 'ALG' }, grupos: [],
}
const due = { ...exam, hora_servidor_en: '2026-10-29T15:04:00Z' }
const extended = { ...due, horario_ampliado: true, fin_efectivo_en: '2026-10-29T15:15:00Z',
  plazo_cierre_automatico_en: '2026-10-29T15:25:00Z', minutos_ampliacion: 15, ampliado_en: due.hora_servidor_en,
  opciones_ampliacion: [] }
const closed = { ...exam, estado: 'FINALIZADO', tipo_cierre: 'AUTOMATICO',
  hora_servidor_en: '2026-10-29T15:10:00Z', fin_real_en: '2026-10-29T15:10:00Z',
  plazo_cierre_automatico_en: null } satisfies OfficialExamSchedule
const foreign = { ...exam, id_examen: 13, nombre_examen: 'Parcial ajeno', es_creador: false }

function mount(route = path, audience: 'teacher' | 'assistant' = 'teacher') {
  return renderWithRouter(
    <ExamSchedulesProvider audience={audience}>
      <Routes>
        <Route path={path} element={<ExamControlPage />} />
        <Route path="/otra" element={<main><h1>Otra vista</h1><Link to="/siguiente">Siguiente vista</Link></main>} />
        <Route path="/siguiente" element={<h1>Siguiente vista</h1>} />
        <Route path="/formulario" element={
          <Dialog defaultOpen>
            <DialogContent>
              <DialogTitle>Formulario de incidencias</DialogTitle>
              <DialogDescription>Reporte de prueba.</DialogDescription>
              <input aria-label="Descripción de prueba" />
              <DialogClose>Cerrar formulario</DialogClose>
            </DialogContent>
          </Dialog>
        } />
      </Routes>
      <ExamScheduleNotices />
    </ExamSchedulesProvider>,
    { route },
  )
}

function mockList(rows: OfficialExamSchedule[]) {
  return mockApiWith(() => ({ body: { data: rows } }))
}

function finishButton() {
  return screen.findByRole('button', { name: 'Terminar examen' })
}

async function openFinish(user: ReturnType<typeof userEvent.setup>) {
  await user.click(await finishButton())
  return within(screen.getByRole('dialog', { name: '¿Terminar el examen?' }))
}

async function openExtension(user: ReturnType<typeof userEvent.setup>) {
  await user.click(await screen.findByRole('button', { name: 'Ampliar tiempo' }))
  return within(screen.getByRole('dialog', { name: 'Ampliar tiempo' }))
}

async function selectMinutes(user: ReturnType<typeof userEvent.setup>) {
  const form = await openExtension(user)
  await user.click(form.getByRole('combobox', { name: 'Tiempo adicional' }))
  await user.click(screen.getByRole('option', { name: '15 minutos' }))
  return form
}

async function advance(milliseconds: number) {
  await act(async () => { await vi.advanceTimersByTimeAsync(milliseconds) })
}

function useTestClock() {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance', 'Date'] })
  vi.setSystemTime(new Date('2020-01-01T12:00:00.000Z'))
}

beforeAll(() => {
  Element.prototype.hasPointerCapture = vi.fn(() => false)
  Element.prototype.setPointerCapture = vi.fn()
  Element.prototype.releasePointerCapture = vi.fn()
  Element.prototype.scrollIntoView = vi.fn()
})

afterEach(() => {
  session.role = 'Docente'
  vi.useRealTimers()
  vi.unstubAllGlobals()
  sessionStorage.clear()
})

describe('HU-047 · Terminar examen', () => {
  it('muestra un único resumen y solo permite seleccionar exámenes propios en curso', async () => {
    const groups = [
      {
        id_grupo: 1,
        num_grupo: '01',
        gestion: '2026',
        estado: 'ACTIVO',
        id_carrera: 1,
        id_materia: 42,
        cantidad_estudiantes: 30,
        tiene_nomina: true,
      },
      {
        id_grupo: 2,
        num_grupo: '02',
        gestion: '2026',
        estado: 'ACTIVO',
        id_carrera: 1,
        id_materia: 42,
        cantidad_estudiantes: 25,
        tiene_nomina: true,
      },
    ]

    const examWithGroups = { ...exam, grupos: groups }

    const other = {
      ...exam,
      id_examen: 14,
      nombre_examen: 'Segundo parcial',
      grupos: groups.slice(0, 1),
    }
    mockList([examWithGroups, foreign, other, { ...closed, id_examen: 9, nombre_examen: 'Anterior', hora_servidor_en: exam.hora_servidor_en,
        fin_real_en: '2026-10-29T14:18:00Z' },
      { ...exam, id_examen: 10, nombre_examen: 'Futuro', estado: 'PROGRAMADO' }])
    const user = userEvent.setup()
    mount()

    expect(screen.getByRole('status')).toHaveTextContent('Cargando exámenes')
    const select = await screen.findByRole('combobox', { name: 'Examen' })
    expect(screen.getByRole('heading', { name: exam.nombre_examen })).toBeInTheDocument()
    expect(screen.getByText('Grupos asociados').nextElementSibling).toHaveTextContent(/^01, 02$/)
    expect(screen.getByText('Horario programado original')).toBeInTheDocument()
    expect(screen.getByText('En curso')).toBeInTheDocument()
    expect(screen.getAllByRole('button', { name: 'Terminar examen' })).toHaveLength(1)
    await user.click(select)
    // La vista compartida también lista la colaboración en curso; finalizarla sigue sin ofrecerse (prueba siguiente).
    expect(screen.getAllByRole('option')).toHaveLength(3)
    expect(screen.queryByRole('option', { name: /Anterior|Futuro/ })).not.toBeInTheDocument()
    await user.click(screen.getByRole('option', { name: /Segundo parcial/ }))
    expect(screen.getByRole('heading', { name: 'Segundo parcial' })).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: exam.nombre_examen })).not.toBeInTheDocument()
    expect(screen.getByText('Grupo asociado').nextElementSibling).toHaveTextContent(/^01$/)
  })

  it('muestra el vacío y permite reintentar una carga fallida', async () => {
    let first = true
    mockApiWith(() => {
      if (!first) return { body: { data: [] } }
      first = false
      return { status: 500, body: { message: 'Error de carga' } }
    })
    mount()
    expect(await screen.findByRole('alert')).toHaveTextContent('No se pudo cargar')
    await userEvent.setup().click(screen.getByRole('button', { name: 'Reintentar' }))
    expect(await screen.findByText('No tiene exámenes en curso')).toBeInTheDocument()
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
  })

  it('no ofrece terminar ni ampliar un examen en el que solo se colabora', async () => {
    mockList([{ ...foreign, hora_servidor_en: due.hora_servidor_en }])
    mount()
    // La hora ya venció: el aviso de HU-047 se abre sobre la vista.
    const dialog = await screen.findByRole('dialog', { name: 'Fin del horario del examen' })
    expect(within(dialog).queryByRole('button', { name: /Terminar|Ampliar/ })).not.toBeInTheDocument()
    await userEvent.setup().click(within(dialog).getByRole('button', { name: 'Cerrar' }))
    expect(screen.getByRole('heading', { name: foreign.nombre_examen })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Terminar examen|Ampliar tiempo/ })).not.toBeInTheDocument()
  })

  it.each(['Cancelar', 'Cerrar confirmación', 'Escape'])('permite salir con %s sin enviar una mutación', async (exit) => {
    const { calls } = mockList([due])
    const user = userEvent.setup()
    mount()
    const dialog = await openFinish(user)
    expect(dialog.getByRole('button', { name: 'Cancelar' })).toHaveFocus()
    expect(dialog.getByText(/Al finalizar el examen, no podrá registrar nuevos ingresos/)).toHaveTextContent(
      'reportar nuevas incidencias ni utilizar el cronómetro. Esta acción es irreversible.',
    )
    expect(dialog.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()
    if (exit === 'Escape') await user.keyboard('{Escape}')
    else await user.click(dialog.getByRole('button', { name: exit }))
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(calls.every(({ method }) => method === 'GET')).toBe(true)
  })

  it('envía una sola finalización, confirma el resultado y pasa al siguiente examen', async () => {
    let respond!: (response: Response) => void
    const original = [{ ...exam }, { ...exam, id_examen: 14, nombre_examen: 'Siguiente parcial' }]
    const fetch = vi.fn((_: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST') return new Promise<Response>((resolve) => { respond = resolve })
      return Promise.resolve(Response.json({ data: original }))
    })
    vi.stubGlobal('fetch', fetch)
    const user = userEvent.setup()
    mount()
    await user.dblClick((await openFinish(user)).getByRole('button', { name: 'Terminar examen' }))
    expect(fetch.mock.calls.filter(([, init]) => init?.method === 'POST')).toHaveLength(1)
    const finished = { ...closed, tipo_cierre: 'MANUAL',
      hora_servidor_en: exam.hora_servidor_en, fin_real_en: exam.hora_servidor_en } satisfies OfficialExamSchedule
    original[0] = finished
    respond(Response.json({ data: finished }))

    expect(await screen.findByText('Examen finalizado correctamente')).toBeVisible()
    expect(screen.getByRole('heading', { name: 'Siguiente parcial' })).toBeVisible()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('advierte y pide confirmar al terminar antes del fin efectivo', async () => {
    mockList([exam])
    const user = userEvent.setup()
    mount()
    const dialog = await openFinish(user)

    expect(dialog.getByRole('status')).toHaveTextContent('aún no llega a su hora de finalización (11:00)')
    expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeEnabled()
    expect(dialog.getByRole('button', { name: 'Terminar examen' })).toBeEnabled()
  })

  it('no advierte al terminar cuando ya pasó el fin efectivo', async () => {
    mockList([due])
    const user = userEvent.setup()
    mount()
    const dialog = await openFinish(user)

    expect(dialog.queryByRole('status')).not.toBeInTheDocument()
  })

  it('termina antes del fin efectivo solo tras confirmar y no antes', async () => {
    const { calls } = mockApiWith(({ method }) => method === 'POST'
      ? { body: { data: { ...closed, tipo_cierre: 'MANUAL' } } }
      : { body: { data: [exam] } })
    const user = userEvent.setup()
    mount()
    const dialog = await openFinish(user)
    expect(calls.filter(({ method }) => method === 'POST')).toHaveLength(0)
    await user.click(dialog.getByRole('button', { name: 'Terminar examen' }))

    expect(await screen.findByText('Examen finalizado correctamente')).toBeVisible()
    expect(calls.filter(({ method }) => method === 'POST')).toHaveLength(1)
  })

  it('ofrece solo las opciones de ampliación que entrega el servidor', async () => {
    mockList([{ ...due, opciones_ampliacion: [5, 25] }])
    const user = userEvent.setup()
    mount()
    const form = await openExtension(user)
    await user.click(form.getByRole('combobox', { name: 'Tiempo adicional' }))

    expect(screen.getAllByRole('option').map((option) => option.textContent)).toEqual(['5 minutos', '25 minutos'])
  })

  it('no ofrece ampliar a un rol sin la capacidad de ampliación ni si el servidor no da opciones', async () => {
    session.role = 'Auxiliar'
    mockList([due])
    mount()
    await finishButton()
    expect(screen.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()
  })

  it('usa el reloj de servidor y muestra la ampliación al alcanzar la hora oficial', async () => {
    useTestClock()
    mockList([{ ...exam, hora_servidor_en: '2026-10-29T14:59:59Z' }])
    mount()
    await advance(0)
    expect(screen.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()
    await advance(1_000)
    expect(screen.getByText('Fin del horario del examen')).toBeVisible()
    expect(screen.getByRole('button', { name: 'Ampliar tiempo' })).toBeEnabled()
    expect(screen.getByRole('button', { name: 'Terminar examen' })).toBeEnabled()
    expect(screen.getByText(/se finalizará automáticamente a las 11:10/)).toBeVisible()
  })

  it('muestra la vista previa y conserva el fin original al ampliar solo con minutos', async () => {
    let current = due
    const { calls } = mockApiWith(({ method }) => {
      if (method === 'POST') {
        current = extended
        return { body: { data: current } }
      }
      return { body: { data: [current] } }
    })
    const user = userEvent.setup()
    mount()
    const form = await selectMinutes(user)
    expect(form.getByText('11:15')).toBeVisible()
    expect(form.getByRole('button', { name: 'Confirmar ampliación' })).toBeEnabled()
    await user.dblClick(form.getByRole('button', { name: 'Confirmar ampliación' }))

    expect(await screen.findByText('Horario ampliado correctamente')).toBeVisible()
    expect(screen.getByText('Fin oficial vigente (ampliado)')).toBeVisible()
    expect(screen.getByText('09:00–11:00')).toBeVisible()
    expect(screen.getByText('11:15')).toBeVisible()
    expect(screen.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()
    expect(calls.filter(({ method }) => method === 'POST')).toEqual([expect.objectContaining({
      url: expect.stringMatching(/\/examenes\/8\/ampliar-horario$/),
      body: { minutos_adicionales: 15 },
    })])
  })

  it('permite cancelar una ampliación y muestra el 422 de ambiente al volver a intentar', async () => {
    const { calls } = mockApiWith(({ method }) => method === 'POST'
      ? { status: 422, body: { message: 'Validación fallida', errors: { minutos_adicionales: ['Ambiente ocupado.'] } } }
      : { body: { data: [due] } })
    const user = userEvent.setup()
    mount()
    const cancelled = await openExtension(user)
    await user.click(cancelled.getByRole('button', { name: 'Cancelar' }))
    expect(calls.filter(({ method }) => method === 'POST')).toHaveLength(0)

    const form = await selectMinutes(user)
    await user.click(form.getByRole('button', { name: 'Confirmar ampliación' }))
    expect(await form.findByRole('alert')).toHaveTextContent('Ambiente ocupado.')
  })

  it('avisa al fin ampliado sin volver a ofrecer ampliación', async () => {
    useTestClock()
    mockList([{ ...extended, hora_servidor_en: '2026-10-29T15:14:59Z' }])
    mount()
    await advance(0)
    expect(screen.getByText('Fin oficial vigente (ampliado)')).toBeVisible()
    await advance(1_000)
    expect(screen.getByText(/ha alcanzado su hora de finalización ampliada.*11:25/)).toBeVisible()
    expect(screen.getByRole('button', { name: 'Terminar examen' })).toBeEnabled()
    expect(screen.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()
  })

  it('muestra el cambio de día en el fin oficial y el plazo', async () => {
    mockList([{
      ...extended, inicio_programado: '2026-10-30T02:00:00Z', fin_programado_en: '2026-10-30T03:55:00Z',
      fin_efectivo_en: '2026-10-30T04:10:00Z', plazo_cierre_automatico_en: '2026-10-30T04:20:00Z',
      hora_servidor_en: '2026-10-30T04:11:00Z',
    }])
    mount()
    const officialEnd = await screen.findByText(/hora de finalización ampliada.*00:20/)
    expect(officialEnd).toHaveTextContent(/30.*00:20/)
    expect(screen.getByText(/30.*00:10/)).toBeVisible()
  })

  it('descarta una lectura que empezó antes de confirmar el cierre', async () => {
    useTestClock()
    let reads = 0
    let answerStale!: (response: Response) => void
    vi.stubGlobal('fetch', vi.fn((_: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST') return Promise.resolve(Response.json({ data: closed }))
      reads += 1
      if (reads === 2) return new Promise<Response>((resolve) => { answerStale = resolve })
      return Promise.resolve(Response.json({ data: reads === 1 ? [due] : [closed] }))
    }))
    mount()
    await advance(0)
    await advance(3_000)
    fireEvent.click(screen.getByRole('button', { name: 'Terminar examen' }))
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Terminar examen' }))
    await advance(0)
    expect(screen.getByText('Examen finalizado correctamente')).toBeVisible()
    await act(async () => answerStale(Response.json({ data: [due] })))
    await advance(1)
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
    expect(screen.getByText('No tiene exámenes en curso')).toBeVisible()
  })

  it('conserva el plazo al recargar e invalida el modal al vencer, sin anticipar FINALIZADO', async () => {
    useTestClock()
    const almostExpired = { ...due, hora_servidor_en: '2026-10-29T15:09:59Z' }
    mockList([almostExpired])
    const first = mount()
    await advance(0)
    expect(screen.getByRole('dialog', { name: 'Fin del horario del examen' })).toBeVisible()
    first.unmount()
    mount()
    await advance(0)
    fireEvent.click(screen.getByRole('button', { name: 'Terminar examen' }))
    expect(screen.getByRole('dialog')).toBeVisible()
    await advance(1_000)
    const pending = screen.getByRole('dialog', { name: 'Pendiente de cierre automático' })
    expect(within(pending).queryByRole('button', { name: 'Terminar examen' })).not.toBeInTheDocument()
    fireEvent.click(within(pending).getByRole('button', { name: 'Cerrar' }))
    expect(screen.getByText('En curso')).toBeVisible()
    expect(screen.queryByRole('button', { name: 'Terminar examen' })).not.toBeInTheDocument()
  })

  it.each(['Terminar examen', 'Ampliar tiempo'])('invalida el modal de %s al detectar un cierre externo', async (action) => {
    useTestClock()
    let current = due
    mockApiWith(() => ({ body: { data: [current] } }))
    mount()
    await advance(0)
    fireEvent.click(screen.getByRole('button', { name: action }))
    expect(screen.getByRole('dialog')).toBeVisible()
    current = closed
    await advance(3_000)
    expect(screen.getByRole('dialog', { name: 'Examen finalizado automáticamente' })).toBeVisible()
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument()
  })

  it.each([
    [403, 'No tiene autorización para finalizar este examen.'],
    [409, 'El examen ya no está disponible.'],
    [429, 'Intente nuevamente en 8 s.'],
  ])('maneja el HTTP %s de finalización', async (status, message) => {
    mockApiWith(({ method }) => method === 'POST'
      ? { status, body: { message: 'El examen ya no está disponible.' }, headers: { 'Retry-After': '8' } }
      : { body: { data: [exam] } })
    const user = userEvent.setup()
    mount()
    const form = await openFinish(user)
    await user.click(form.getByRole('button', { name: 'Terminar examen' }))
    expect(await form.findByRole('alert')).toHaveTextContent(message)
  })
})

describe('HU-047 · Aviso fuera de la vista', () => {
  it('espera a que termine otro formulario abierto antes de mostrar el aviso', async () => {
    mockList([due])
    const user = userEvent.setup()
    mount('/formulario')
    const form = await screen.findByRole('dialog', { name: 'Formulario de incidencias' })
    await user.type(within(form).getByRole('textbox'), 'Descripción en edición')
    expect(screen.getAllByRole('dialog')).toHaveLength(1)
    expect(within(form).getByRole('textbox')).toHaveValue('Descripción en edición')
    await user.click(within(form).getByRole('button', { name: 'Cerrar formulario' }))
    expect(await screen.findByRole('dialog', { name: 'Fin del horario del examen' })).toBeVisible()
  })

  it('recupera un cierre reciente al recargar y conserva el descarte de esa sesión', async () => {
    mockList([closed, { ...closed, id_examen: 12, nombre_examen: 'Finalizado ayer',
      fin_real_en: '2026-10-28T15:10:00Z' }])
    const user = userEvent.setup()
    const original = mount('/otra')
    await screen.findByRole('dialog', { name: 'Examen finalizado automáticamente' })
    original.unmount()
    const recovered = mount('/otra')
    const event = await screen.findByRole('dialog', { name: 'Examen finalizado automáticamente' })
    expect(event).toHaveTextContent('Parcial de Álgebra')
    await user.click(within(event).getByRole('button', { name: 'Aceptar' }))
    recovered.unmount()
    const { calls } = mockList([closed])
    mount('/otra')
    await act(async () => { await Promise.resolve() })
    expect(calls).toHaveLength(1)
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('encola los exámenes simultáneos y abre la acción global sin cambiar de vista', async () => {
    const { calls } = mockList([due, { ...due, id_examen: 9, nombre_examen: 'Segundo parcial' }])
    const user = userEvent.setup()
    mount('/otra')
    const first = await screen.findByRole('dialog', { name: 'Fin del horario del examen' })
    expect(first).toHaveTextContent('Parcial de Álgebra')
    await user.click(within(first).getByRole('button', { name: 'Cerrar' }))
    expect(screen.getByRole('dialog')).toHaveTextContent('Segundo parcial')
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Ampliar tiempo' }))
    const form = screen.getByRole('dialog', { name: 'Ampliar tiempo' })
    await user.click(within(form).getByRole('button', { name: 'Cancelar' }))
    expect(screen.getByRole('heading', { name: 'Otra vista' })).toBeVisible()
    await user.click(screen.getByRole('link', { name: 'Siguiente vista' }))
    expect(screen.getByRole('heading', { name: 'Siguiente vista' })).toBeVisible()
    expect(calls).toHaveLength(1)
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('avisa al auxiliar, sustituye el hito cuando se amplía y comunica el cierre sin acciones', async () => {
    useTestClock()
    let current = due
    const { calls } = mockApiWith(() => ({ body: { data: [current] } }))
    mount('/otra', 'assistant')
    await advance(0)
    expect(screen.getByText(/Permanezca a la espera/)).toBeVisible()
    expect(screen.queryByRole('link', { name: /Terminar examen/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Ampliar tiempo' })).not.toBeInTheDocument()

    current = extended
    await advance(3_000)
    expect(screen.getByText(/en 15 minutos.*finalización es 11:15/)).toBeVisible()
    expect(screen.queryByText(/Permanezca a la espera/)).not.toBeInTheDocument()

    current = { ...extended, hora_servidor_en: '2026-10-29T15:15:00Z' }
    await advance(3_000)
    expect(screen.getByText(/hora de finalización ampliada.*11:25/)).toBeVisible()

    current = { ...closed, hora_servidor_en: '2026-10-29T15:25:00Z', fin_real_en: '2026-10-29T15:25:00Z' }
    await advance(3_000)
    expect(screen.getByRole('dialog', { name: 'Examen finalizado automáticamente' })).toBeVisible()
    expect(screen.queryByRole('link', { name: /Terminar examen/ })).not.toBeInTheDocument()
    expect(calls.every(({ url }) => url.endsWith('/auxiliar/examenes/horario'))).toBe(true)
  })

  it('no reabre un aviso descartado y respeta Retry-After en recargas y foco', async () => {
    useTestClock()
    let requests = 0
    const { calls } = mockApiWith(() => ++requests === 2 ? { status: 429, headers: { 'Retry-After': '9' } }
      : { body: { data: [due] } })
    mount('/otra')
    await advance(0)
    fireEvent.click(screen.getByRole('button', { name: 'Cerrar' }))
    await advance(3_000)
    fireEvent(window, new Event('focus'))
    await advance(8_999)
    expect(calls).toHaveLength(2)
    await advance(1)
    expect(calls).toHaveLength(3)
    expect(screen.queryByRole('link', { name: /Terminar examen/ })).not.toBeInTheDocument()
  })
})
