import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { mockApiWith, type RecordedRequest } from '@/test/http'
import { renderWithRouter } from '@/test/render'
import { ClassroomsPage } from './ClassroomsPage'

function room(number: number) {
  return {
    id_ambiente: number,
    nro_aula: `Aula ${String(number).padStart(2, '0')}`,
    capacidad: 30,
    ubicacion: 'Módulo A',
    activo: true,
  }
}

function pageOf(page: number, total: number) {
  const first = (page - 1) * 10 + 1
  const last = Math.min(page * 10, total)
  const data = Array.from({ length: Math.max(0, last - first + 1) }, (_, index) => room(first + index))

  return {
    data,
    meta: { current_page: page, per_page: 10, total, last_page: Math.max(1, Math.ceil(total / 10)) },
  }
}

const requestedPage = (request: RecordedRequest) => Number(new URL(request.url).searchParams.get('page') ?? 1)

function stubCatalog(total: number) {
  return mockApiWith((request) => {
    if (request.method === 'POST') {
      return { status: 201, body: { data: room(99) } }
    }

    return { body: pageOf(requestedPage(request), total) }
  })
}

describe('ClassroomsPage', () => {
  it('lista de a diez, muestra el rango y pide la página siguiente al servidor', async () => {
    const backend = stubCatalog(23)
    const user = userEvent.setup()

    renderWithRouter(<ClassroomsPage />)

    expect(await screen.findByText('Aula 01')).toBeInTheDocument()
    expect(within(screen.getByRole('table')).getAllByRole('row')).toHaveLength(11)
    expect(screen.getByText('1–10 de 23 ambientes')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /Siguiente/ }))

    expect(await screen.findByText('Aula 11')).toBeInTheDocument()
    expect(screen.getByText('11–20 de 23 ambientes')).toBeInTheDocument()
    expect(backend.calls.map(requestedPage)).toEqual([1, 2])
  })

  it('sin ambientes muestra el estado vacío y ningún paginador', async () => {
    stubCatalog(0)

    renderWithRouter(<ClassroomsPage />)

    expect(await screen.findByText('Aún no hay ambientes registrados')).toBeInTheDocument()
    expect(screen.queryByRole('navigation', { name: 'Paginación' })).not.toBeInTheDocument()
  })

  it('el formulario no se estira con la lista: su tarjeta se alinea al inicio', async () => {
    stubCatalog(23)

    renderWithRouter(<ClassroomsPage />)
    await screen.findByText('Aula 01')

    const form = screen.getByRole('button', { name: /Registrar ambiente/i }).closest('form')
    const grid = form?.closest('.grid')

    expect(grid).toHaveClass('items-start')
  })

  it('al registrar un ambiente desde otra página vuelve a la primera', async () => {
    const backend = stubCatalog(23)
    const user = userEvent.setup()

    renderWithRouter(<ClassroomsPage />)
    await screen.findByText('Aula 01')
    await user.click(screen.getByRole('button', { name: /Siguiente/ }))
    await screen.findByText('Aula 11')

    await user.type(screen.getByLabelText(/Nombre del ambiente/i), 'Aula 99')
    await user.type(screen.getByRole('spinbutton', { name: 'Capacidad' }), '30')
    await user.type(screen.getByLabelText(/Ubicación/i), 'Módulo C')
    await user.click(screen.getByRole('button', { name: /Registrar ambiente/i }))

    await waitFor(() => expect(screen.getByText('Aula 01')).toBeInTheDocument())
    expect(screen.getByRole('status')).toHaveTextContent('"Aula 99" fue registrado correctamente.')
    expect(backend.calls.filter((call) => call.method === 'GET').map(requestedPage)).toEqual([1, 2, 1])
  })
})
