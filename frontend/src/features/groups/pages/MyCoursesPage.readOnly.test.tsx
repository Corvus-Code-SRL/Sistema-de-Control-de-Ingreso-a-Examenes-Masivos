import { screen, waitFor } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { MyCoursesPage } from './MyCoursesPage'
import { makeForeignGroup, makeGroup, makeSubject } from '@/test/fixtures'
import { mockApi } from '@/test/http'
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

const isAssistantGroups = (url: string) => /\/auxiliar\/grupos$/.test(url)

describe('MyCoursesPage — solo lectura del Auxiliar', () => {
  it('lista los grupos del auxiliar desde su propio endpoint, sin ir al catálogo de materias', async () => {
    const calls: string[] = []
    mockApi([
      {
        matches: (url) => {
          calls.push(url)
          return isAssistantGroups(url)
        },
        body: {
          data: [
            { grupo: makeGroup(), materia: makeSubject() },
            { grupo: makeForeignGroup({ id_grupo: 101, num_grupo: '4' }), materia: makeSubject() },
          ],
        },
      },
    ])

    renderWithRouter(<MyCoursesPage />, { route: '/mis-cursos' })

    expect(await screen.findByRole('link', { name: /bases de datos i · grupo 1/i })).toHaveAttribute(
      'href',
      '/grupos/100'
    )
    expect(screen.getByRole('link', { name: /bases de datos i · grupo 4/i })).toBeInTheDocument()
    expect(calls.every(isAssistantGroups)).toBe(true)
  })

  it('no ofrece «Ir a Materias» ni en la cabecera ni en el estado vacío', async () => {
    mockApi([{ matches: isAssistantGroups, body: { data: [] } }])

    renderWithRouter(<MyCoursesPage />, { route: '/mis-cursos' })

    expect(await screen.findByText('Aún no tiene grupos')).toBeInTheDocument()
    await waitFor(() => expect(screen.queryByRole('link', { name: 'Ir a Materias' })).not.toBeInTheDocument())
    expect(screen.getByText(/lo registra como auxiliar/i)).toBeInTheDocument()
  })
})
