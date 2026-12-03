import { act, fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState, type ComponentProps } from 'react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { NumberInput } from './NumberInput'

type HarnessProps = Partial<Omit<ComponentProps<typeof NumberInput>, 'value' | 'onValueChange'>> & {
  initial?: string
  onChange?: (value: string) => void
}

// Campo controlado, como lo usan los formularios: el valor vive en el estado de quien lo renderiza.
function Harness({ initial = '5', onChange, ...props }: HarnessProps) {
  const [value, setValue] = useState(initial)

  return (
    <>
      <label htmlFor="capacidad">Capacidad</label>
      <NumberInput
        id="capacidad"
        label="capacidad"
        {...props}
        value={value}
        onValueChange={(next) => {
          setValue(next)
          onChange?.(next)
        }}
      />
    </>
  )
}

function stepperOf(container: HTMLElement) {
  const stepper = container.querySelector<HTMLElement>('[data-slot="number-stepper"]')
  if (!stepper) throw new Error('El campo no tiene stepper de escritorio.')

  return {
    up: within(stepper).getByRole('button', { name: 'Aumentar capacidad' }),
    down: within(stepper).getByRole('button', { name: 'Disminuir capacidad' }),
  }
}

const field = () => screen.getByRole('spinbutton', { name: 'Capacidad' })

afterEach(() => {
  vi.useRealTimers()
})

describe('NumberInput · stepper de escritorio', () => {
  it('es un campo numérico con nombre y con los dos botones apilados dentro', () => {
    const { container } = render(<Harness />)
    const { up, down } = stepperOf(container)

    expect(field()).toHaveValue(5)
    expect(up).toHaveAttribute('type', 'button')
    expect(down).toHaveAttribute('type', 'button')
    expect(up.compareDocumentPosition(down) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('aumenta y disminuye un paso por clic, sin repetirlo', async () => {
    const user = userEvent.setup()
    const onChange = vi.fn()
    const { container } = render(<Harness onChange={onChange} />)
    const { up, down } = stepperOf(container)

    await user.click(up)
    expect(field()).toHaveValue(6)

    await user.click(down)
    await user.click(down)
    expect(field()).toHaveValue(4)
    expect(onChange.mock.calls.map(([value]) => value)).toEqual(['6', '5', '4'])
  })

  it('respeta el paso configurado', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness initial="10" step={5} />)

    await user.click(stepperOf(container).up)

    expect(field()).toHaveValue(15)
  })

  it('no pasa del máximo y se ve atenuado', async () => {
    const user = userEvent.setup()
    const onChange = vi.fn()
    const { container } = render(<Harness initial="10" max={10} onChange={onChange} />)
    const { up, down } = stepperOf(container)

    expect(up).toHaveAttribute('aria-disabled', 'true')
    expect(down).not.toHaveAttribute('aria-disabled')

    await user.click(up)
    expect(field()).toHaveValue(10)
    expect(onChange).not.toHaveBeenCalled()
  })

  it('no baja del mínimo y se ve atenuado', async () => {
    const user = userEvent.setup()
    const onChange = vi.fn()
    const { container } = render(<Harness initial="1" min={1} onChange={onChange} />)
    const { up, down } = stepperOf(container)

    expect(down).toHaveAttribute('aria-disabled', 'true')
    expect(up).not.toHaveAttribute('aria-disabled')

    await user.click(down)
    expect(field()).toHaveValue(1)
    expect(onChange).not.toHaveBeenCalled()
  })

  it('un paso que se pasaría del límite se queda en el límite', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness initial="8" max={10} step={5} />)

    await user.click(stepperOf(container).up)

    expect(field()).toHaveValue(10)
  })

  it('con el campo vacío, cualquiera de los dos botones empieza en el mínimo', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness initial="" min={1} />)

    await user.click(stepperOf(container).down)
    expect(field()).toHaveValue(1)

    await user.clear(field())
    await user.click(stepperOf(container).up)
    expect(field()).toHaveValue(1)
  })

  it('con el campo bloqueado los botones no responden', () => {
    const { container, rerender } = render(<Harness disabled />)
    const { up, down } = stepperOf(container)

    expect(up).toBeDisabled()
    expect(down).toBeDisabled()

    rerender(<Harness readOnly />)
    expect(stepperOf(container).up).toBeDisabled()
  })

  it('el clic con el ratón deja el foco en el campo, para seguir con las flechas del teclado', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness />)

    await user.click(stepperOf(container).up)

    expect(field()).toHaveFocus()
  })

  it('con teclado, Enter sobre un botón del stepper da un solo paso', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness />)

    stepperOf(container).up.focus()
    await user.keyboard('{Enter}')

    expect(field()).toHaveValue(6)
  })

  it('lo que se escribe no se corrige y el campo se marca inválido fuera de rango', async () => {
    const user = userEvent.setup()
    render(<Harness initial="" min={1} max={10} />)

    await user.type(field(), '99')

    expect(field()).toHaveValue(99)
    expect(field()).toHaveAttribute('aria-invalid', 'true')
  })
})

describe('NumberInput · mantener presionado', () => {
  const press = (button: HTMLElement) => fireEvent.pointerDown(button, { button: 0 })
  const advance = (ms: number) => act(() => void vi.advanceTimersByTime(ms))

  it('da un paso al presionar, espera 400 ms y luego repite cada 80 ms hasta soltar', () => {
    vi.useFakeTimers()
    const { container } = render(<Harness initial="1" />)
    const { up } = stepperOf(container)

    press(up)
    expect(field()).toHaveValue(2)

    advance(399)
    expect(field()).toHaveValue(2)
    advance(1)
    expect(field()).toHaveValue(3)

    advance(80)
    expect(field()).toHaveValue(4)
    advance(80)
    expect(field()).toHaveValue(5)

    fireEvent.pointerUp(up)
    advance(1000)
    expect(field()).toHaveValue(5)
  })

  it('se detiene al salir del botón', () => {
    vi.useFakeTimers()
    const { container } = render(<Harness initial="1" />)
    const { up } = stepperOf(container)

    press(up)
    advance(400)
    expect(field()).toHaveValue(3)

    fireEvent.pointerLeave(up)
    advance(1000)
    expect(field()).toHaveValue(3)
  })

  it('se detiene sola al llegar al límite', () => {
    vi.useFakeTimers()
    const onChange = vi.fn()
    const { container } = render(<Harness initial="6" max={8} onChange={onChange} />)
    const { up } = stepperOf(container)

    press(up)
    advance(400)
    expect(field()).toHaveValue(8)
    expect(up).toHaveAttribute('aria-disabled', 'true')

    advance(2000)
    expect(onChange.mock.calls.map(([value]) => value)).toEqual(['7', '8'])
  })

  it('baja con el botón de abajo y respeta el mínimo', () => {
    vi.useFakeTimers()
    const { container } = render(<Harness initial="3" min={1} />)
    const { down } = stepperOf(container)

    press(down)
    advance(400)
    expect(field()).toHaveValue(1)

    advance(2000)
    expect(field()).toHaveValue(1)
  })

  it('un botón del stepper bloqueado no repite', () => {
    vi.useFakeTimers()
    const onChange = vi.fn()
    const { container } = render(<Harness disabled onChange={onChange} />)

    press(stepperOf(container).up)
    advance(2000)

    expect(onChange).not.toHaveBeenCalled()
  })
})

describe('NumberInput · celular', () => {
  it('conserva los botones − y + a los lados, con el mismo nombre', async () => {
    const user = userEvent.setup()
    const { container } = render(<Harness />)
    const [minus, plus] = Array.from(container.querySelectorAll<HTMLElement>('[data-step="mobile"]'))

    expect(minus).toHaveAccessibleName('Disminuir capacidad')
    expect(plus).toHaveAccessibleName('Aumentar capacidad')

    await user.click(plus)
    await user.click(plus)
    await user.click(minus)

    expect(field()).toHaveValue(6)
  })

  it('el stepper de escritorio y los botones del celular se alternan solo con CSS', () => {
    const { container } = render(<Harness />)
    const stepper = container.querySelector('[data-slot="number-stepper"]')
    const mobileGroup = container.querySelector('[data-step="mobile"]')?.closest('[data-slot="input-group-addon"]')

    expect(stepper).toHaveClass('hidden', 'md:flex')
    expect(mobileGroup).toHaveClass('md:hidden')
  })

  it('el campo no deja ver los controles nativos del navegador', () => {
    render(<Harness />)

    expect(field()).toHaveClass('[appearance:textfield]')
    expect(field().className).toContain('[&::-webkit-inner-spin-button]:appearance-none')
  })
})
