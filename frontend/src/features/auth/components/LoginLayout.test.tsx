import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import berto from '@/assets/logos/berto-color-oscuro-animado.svg'
import bertoWaving from '@/assets/logos/berto-cuerpo-saludo-oscuro-animado.svg'
import { LoginLayout } from './LoginLayout'

describe('LoginLayout', () => {
  it('muestra a Berto junto al nombre, como imagen decorativa', () => {
    const { container } = render(<LoginLayout>formulario</LoginLayout>)
    const logo = container.querySelector('aside img')

    expect(logo).toHaveAttribute('src', berto)
    expect(logo).toHaveAttribute('alt', '')
    expect(screen.getByText('SCIEM')).toBeInTheDocument()
  })

  it('muestra a Berto de cuerpo entero saludando, decorativo y solo en pantallas grandes', () => {
    const { container } = render(<LoginLayout>formulario</LoginLayout>)
    const waving = [...container.querySelectorAll('aside img')].find((img) => img.getAttribute('src') === bertoWaving)

    expect(waving).toBeDefined()
    expect(waving).toHaveAttribute('alt', '')
    // En el celular el panel es una barra superior: no hay lugar para el cuerpo entero.
    expect(waving?.closest('.hidden')).not.toBeNull()
  })
})
