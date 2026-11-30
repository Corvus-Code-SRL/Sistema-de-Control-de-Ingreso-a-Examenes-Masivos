import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { ConfirmDialog, type ConfirmDialogProps } from './ConfirmDialog'

function renderDialog(overrides: Partial<ConfirmDialogProps> = {}) {
  const props: ConfirmDialogProps = {
    open: true,
    onOpenChange: vi.fn(),
    title: '¿Cerrar sesión?',
    description: 'Tendrá que ingresar de nuevo.',
    confirmLabel: 'Cerrar sesión',
    pendingLabel: 'Cerrando sesión…',
    tone: 'danger',
    onConfirm: vi.fn(),
    ...overrides,
  }

  render(<ConfirmDialog {...props} />)

  return props
}

describe('ConfirmDialog', () => {
  it('es un alertdialog con título y descripción, y el foco empieza en Cancelar', () => {
    renderDialog()

    const dialog = screen.getByRole('alertdialog', { name: '¿Cerrar sesión?' })

    expect(dialog).toHaveAccessibleDescription('Tendrá que ingresar de nuevo.')
    expect(screen.getByRole('button', { name: 'Cancelar' })).toHaveFocus()
  })

  it('Cancelar cierra sin confirmar', async () => {
    const props = renderDialog()

    await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }))

    expect(props.onOpenChange).toHaveBeenCalledWith(false)
    expect(props.onConfirm).not.toHaveBeenCalled()
  })

  it('Esc cierra sin confirmar', async () => {
    const props = renderDialog()

    await userEvent.keyboard('{Escape}')

    expect(props.onOpenChange).toHaveBeenCalledWith(false)
    expect(props.onConfirm).not.toHaveBeenCalled()
  })

  it('confirmar llama a la acción sin cerrar el diálogo por su cuenta', async () => {
    const props = renderDialog()

    await userEvent.click(screen.getByRole('button', { name: 'Cerrar sesión' }))

    expect(props.onConfirm).toHaveBeenCalledTimes(1)
    expect(props.onOpenChange).not.toHaveBeenCalled()
  })

  it('mientras la acción está en curso no se puede cerrar ni repetir', async () => {
    const props = renderDialog({ pending: true })

    expect(screen.getByRole('button', { name: 'Cancelar' })).toBeDisabled()
    expect(screen.getByRole('button', { name: /Cerrando sesión/ })).toBeDisabled()

    await userEvent.keyboard('{Escape}')

    expect(props.onOpenChange).not.toHaveBeenCalled()
    expect(screen.getByRole('alertdialog')).toBeInTheDocument()
  })
})
