import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import { DatePicker } from './DatePicker'

function ResettableDate() {
  const [value, setValue] = useState('')
  const [resetKey, setResetKey] = useState(0)

  return (
    <>
      <DatePicker aria-label="Desde" value={value} resetKey={resetKey} onChange={setValue} />
      <button
        type="button"
        onClick={() => {
          setValue('')
          setResetKey((key) => key + 1)
        }}
      >
        Limpiar
      </button>
    </>
  )
}

describe('DatePicker — restablecimiento desde fuera', () => {
  it.each([
    ['a medias', '1512'],
    ['completa', '15122026'],
  ])('borra una fecha %s', async (_case, digits) => {
    const user = userEvent.setup()
    render(<ResettableDate />)
    const field = screen.getByRole('textbox', { name: 'Desde' })

    await user.type(field, digits)
    expect(field).not.toHaveValue('')

    await user.click(screen.getByRole('button', { name: 'Limpiar' }))

    expect(field).toHaveValue('')
    expect(field).not.toHaveAttribute('aria-invalid')
  })
})
