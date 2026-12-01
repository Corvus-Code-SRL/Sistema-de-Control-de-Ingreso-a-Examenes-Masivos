import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { SuggestionPanel } from './SuggestionPanel'

function Field({ onPick = vi.fn() }: { onPick?: () => void }) {
  const [value, setValue] = useState('')

  return (
    <div className="group/suggest relative">
      <input aria-label="Código SIS" value={value} onChange={(event) => setValue(event.target.value)} />
      <SuggestionPanel>
        <ul aria-label="Sugerencias">
          <li><button type="button" onClick={onPick}>Adriana Arnez</button></li>
        </ul>
      </SuggestionPanel>
    </div>
  )
}

const panel = () => document.querySelector('[data-slot="suggestion-panel"]')

describe('SuggestionPanel', () => {
  it('flota bajo el campo sin ocupar lugar en el flujo', () => {
    render(<Field />)

    expect(panel()).toHaveClass('absolute', 'top-full', 'inset-x-0')
    // Solo se muestra mientras el foco está en el campo o en sus opciones.
    expect(panel()).toHaveClass('hidden', 'group-focus-within/suggest:block')
  })

  it('Esc lo cierra y vuelve a aparecer al seguir escribiendo', async () => {
    const user = userEvent.setup()
    render(<Field />)

    await user.click(screen.getByRole('textbox', { name: 'Código SIS' }))
    await user.keyboard('{Escape}')
    expect(panel()).toHaveAttribute('hidden')

    await user.keyboard('2')
    expect(panel()).not.toHaveAttribute('hidden')
  })

  it('presionar una opción no le quita el foco al campo y el clic llega', async () => {
    const user = userEvent.setup()
    const onPick = vi.fn()
    render(<Field onPick={onPick} />)
    const input = screen.getByRole('textbox', { name: 'Código SIS' })

    await user.click(input)
    const prevented = !fireEvent.mouseDown(screen.getByRole('button', { name: 'Adriana Arnez' }))
    expect(prevented).toBe(true)

    await user.click(screen.getByRole('button', { name: 'Adriana Arnez' }))
    expect(onPick).toHaveBeenCalledTimes(1)
    expect(input).toHaveFocus()
  })
})
