import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import { SearchInput } from './SearchInput'

function Controlled() {
  const [value, setValue] = useState('')

  return <SearchInput type="search" aria-label="Buscar materias" value={value} onChange={(e) => setValue(e.target.value)} />
}

describe('SearchInput', () => {
  it('es un campo con nombre y la lupa decorativa dentro del mismo grupo', () => {
    const { container } = render(<SearchInput aria-label="Buscar examen" placeholder="Buscar examen" />)
    const field = screen.getByRole('textbox', { name: 'Buscar examen' })
    const group = field.closest('[data-slot="input-group"]')

    expect(group).not.toBeNull()
    expect(group?.querySelector('[data-slot="input-group-addon"] svg')).toHaveAttribute('aria-hidden', 'true')
    expect(container.querySelectorAll('svg')).toHaveLength(1)
  })

  it('la lupa no está posicionada a mano: vive en el flujo del grupo', () => {
    const { container } = render(<SearchInput aria-label="Buscar" />)

    expect(container.querySelector('svg')?.getAttribute('class') ?? '').not.toMatch(/\babsolute\b/)
  })

  it('className va al grupo (ancho) y el resto de las propiedades al campo', () => {
    render(<SearchInput className="sm:w-96" id="buscar" maxLength={20} disabled aria-label="Buscar" />)
    const field = screen.getByRole('textbox', { name: 'Buscar' })

    expect(field.closest('[data-slot="input-group"]')).toHaveClass('sm:w-96')
    expect(field).not.toHaveClass('sm:w-96')
    expect(field).toHaveAttribute('id', 'buscar')
    expect(field).toHaveAttribute('maxlength', '20')
    expect(field).toBeDisabled()
  })

  it('con type="search" es un cuadro de búsqueda y se puede escribir', async () => {
    const user = userEvent.setup()
    render(<Controlled />)

    await user.type(screen.getByRole('searchbox', { name: 'Buscar materias' }), 'cálculo')

    expect(screen.getByRole('searchbox', { name: 'Buscar materias' })).toHaveValue('cálculo')
  })
})
