import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import berto from '@/assets/logos/berto-color-oscuro-animado.svg'
import { LoginLayout } from './LoginLayout'

describe('LoginLayout', () => {
  it('muestra a Berto junto al nombre, como imagen decorativa', () => {
    const { container } = render(<LoginLayout>formulario</LoginLayout>)
    const logo = container.querySelector('aside img')

    expect(logo).toHaveAttribute('src', berto)
    expect(logo).toHaveAttribute('alt', '')
    expect(screen.getByText('SCIEM')).toBeInTheDocument()
  })
})
