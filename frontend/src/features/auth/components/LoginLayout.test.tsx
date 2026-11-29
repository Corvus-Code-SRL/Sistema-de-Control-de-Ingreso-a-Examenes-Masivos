import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import bertoEye from '@/assets/logos/berto-capas/berto-ojo.svg'
import bertoWaving from '@/assets/logos/berto-cuerpo-saludo-oscuro-animado.svg'
import { LoginLayout } from './LoginLayout'

describe('LoginLayout', () => {
  it('muestra a Berto junto al nombre, con el ojo como pieza aparte para seguir al mouse', () => {
    const { container } = render(<LoginLayout>formulario</LoginLayout>)
    const eye = container.querySelector(`aside img[src="${bertoEye}"]`)

    expect(eye).toHaveAttribute('alt', '')
    expect(screen.getByText('SCIEM')).toBeInTheDocument()
  })

  it('el nombre de la universidad va solo, sin facultad ni el logo de la UMSS al lado', () => {
    const { container } = render(<LoginLayout>formulario</LoginLayout>)
    // SCIEM sirve a varias facultades: el ingreso no nombra a ninguna.
    const university = screen.getByText('Universidad Mayor de San Simón')

    expect(screen.queryByText(/Facultad/)).not.toBeInTheDocument()
    // Va directo debajo del título, sin una fila con logo.
    expect(university.previousElementSibling).toHaveTextContent('Control de ingreso a exámenes masivos')
    expect(container.querySelectorAll('aside img[src*="umss"]')).toHaveLength(0)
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
