import { render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-client'
import { ErrorState } from './ErrorState'

const MENSAJE = 'No hay un período académico vigente. Contacte al administrador del sistema para que lo configure.'

describe('ErrorState', () => {
  it('sin período vigente muestra el mensaje del servidor y no ofrece reintentar', () => {
    const error = new ApiError(409, MENSAJE, {}, 'sin_periodo_vigente')

    render(<ErrorState error={error} onRetry={vi.fn()} />)

    expect(screen.getByText('Sin período académico vigente')).toBeInTheDocument()
    expect(screen.getByText(MENSAJE)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /reintentar/i })).not.toBeInTheDocument()
  })

  it('un 409 de otro motivo se muestra como un fallo normal y conserva el reintento', () => {
    const error = new ApiError(409, 'El control de ingreso ya se abrió.', {}, 'otro_motivo')

    render(<ErrorState error={error} onRetry={vi.fn()} />)

    expect(screen.getByText('No se pudo cargar la información')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /reintentar/i })).toBeInTheDocument()
  })

  it('un 403 se rotula como falta de permiso', () => {
    render(<ErrorState error={new ApiError(403, 'No puede ver este recurso.')} />)

    expect(screen.getByText('Sin permiso')).toBeInTheDocument()
  })
})
