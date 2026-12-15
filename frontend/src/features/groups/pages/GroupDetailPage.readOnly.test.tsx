import { screen, within } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { GroupDetailPage } from './GroupDetailPage'
import { makeForeignGroup } from '@/test/fixtures'
import { makeGroupStudent, stubGroupApi } from '@/test/groupStudentFixtures'
import { renderWithRouter } from '@/test/render'

vi.mock('@/features/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/features/auth')>()),
  useCurrentUser: () => ({
    user: { nombre: 'Ana Auxiliar', iniciales: 'AA', area: 'auxiliar' },
    area: 'auxiliar',
    capabilities: ['asignaciones.consultar', 'ingreso.operar'],
  }),
}))

afterEach(() => {
  vi.unstubAllGlobals()
})

function renderPage() {
  return renderWithRouter(<GroupDetailPage />, { route: '/grupos/200', path: '/grupos/:idGrupo' })
}

describe('GroupDetailPage — solo lectura del Auxiliar', () => {
  it('abre el grupo de otro docente con su nómina y sin controles de escritura', async () => {
    stubGroupApi({
      group: makeForeignGroup(),
      students: [makeGroupStudent({ nombre: 'Adriana', apellido_paterno: 'Arnez' })],
    })

    renderPage()

    expect(await within(await screen.findByRole('table')).findByText('Adriana')).toBeInTheDocument()
    expect(screen.queryByText(/no tiene acceso|no es suyo/i)).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /editar grupo/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /cargar nómina/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /registro previo/i })).not.toBeInTheDocument()
  })

  it('con el grupo vacío no habla de cargar la nómina', async () => {
    stubGroupApi({ group: makeForeignGroup({ cantidad_estudiantes: 0 }), students: [] })

    renderPage()

    expect(await screen.findByText('El docente aún no ha cargado la nómina de este grupo.')).toBeInTheDocument()
    expect(screen.queryByText(/Cargar nómina de estudiantes/)).not.toBeInTheDocument()
  })
})
