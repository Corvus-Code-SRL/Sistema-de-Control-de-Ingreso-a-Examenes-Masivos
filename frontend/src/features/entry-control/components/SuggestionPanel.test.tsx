import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import type { StudentMatch, StudentSearchSource } from '../types/entry-control.types'
import { IdentifierSuggestions } from './IdentifierSuggestions'
import { VISIBLE_SUGGESTIONS } from './SuggestionPanel'

/** Alto simulado de cada fila: jsdom no calcula la maquetación. */
const ROW_HEIGHT = 52

const STUDENTS = Array.from(
  { length: 5 },
  (_, index) => ({ id_estudiante: index + 1, cod_sis: `20230190${index}`, nombre_completo: `Estudiante ${index + 1}` }) as StudentMatch
)

const SOURCE: StudentSearchSource = {
  byName: async () => [],
  bySis: async (_examId, prefix) => STUDENTS.filter((student) => student.cod_sis.startsWith(prefix)),
}

function Harness({ onSelect = vi.fn(), source = SOURCE }: { onSelect?: (student: StudentMatch) => void; source?: StudentSearchSource }) {
  const [sis, setSis] = useState('')

  return (
    <>
      <IdentifierSuggestions
        examId={1}
        query={sis}
        disabled={false}
        searchSource={source}
        onSelect={(student) => {
          setSis(student.cod_sis)
          onSelect(student)
        }}
      >
        <input aria-label="Código SIS" value={sis} onChange={(event) => setSis(event.target.value)} />
      </IdentifierSuggestions>
      <button type="button">Siguiente</button>
    </>
  )
}

const field = () => screen.getByRole('textbox', { name: 'Código SIS' })
const panel = () => document.querySelector('[data-slot="suggestion-panel"]')
const scrollArea = () => document.querySelector<HTMLElement>('[data-slot="suggestion-scroll"]')
const list = () => screen.findByRole('list', { name: 'Sugerencias por código SIS' })
const options = async () => within(await list()).getAllByRole('button')

async function search(user: ReturnType<typeof userEvent.setup>, text: string) {
  await user.type(field(), text)

  return options()
}

beforeAll(() => {
  Object.defineProperty(HTMLElement.prototype, 'offsetTop', {
    configurable: true,
    get(this: HTMLElement) {
      const siblings = Array.from(this.parentElement?.children ?? [])
      return siblings.indexOf(this) * ROW_HEIGHT
    },
  })
})

afterEach(() => {
  vi.restoreAllMocks()
})

describe('SuggestionPanel', () => {
  it('muestra como máximo las filas visibles y el resto se recorre con desplazamiento', async () => {
    const user = userEvent.setup()
    render(<Harness />)

    expect(await search(user, '202')).toHaveLength(5)

    expect(scrollArea()).toHaveStyle({ maxHeight: `${VISIBLE_SUGGESTIONS * ROW_HEIGHT}px` })
    expect(scrollArea()).toHaveClass('overflow-y-auto', 'min-h-0')
  })

  it('flota con el ancho del campo, sin salir de la ventana y también con los avisos', async () => {
    const user = userEvent.setup()
    render(<Harness />)

    await user.type(field(), '999')
    expect(await screen.findByText('No hay coincidencias por código SIS.')).toBeInTheDocument()

    expect(panel()).toHaveClass('max-h-(--radix-popover-content-available-height)', 'w-(--radix-popover-trigger-width)')
    expect(panel()).toContainElement(screen.getByText('No hay coincidencias por código SIS.'))
    expect(scrollArea()?.style.maxHeight).toBe('')
  })

  it('un fallo de la búsqueda se avisa dentro del panel', async () => {
    const user = userEvent.setup()
    render(<Harness source={{ ...SOURCE, bySis: async () => Promise.reject(new Error('Sin conexión.')) }} />)

    await user.type(field(), '202')

    expect(panel()).toBeNull()
    expect(await screen.findByRole('alert')).toHaveTextContent('Sin conexión.')
    expect(panel()).toContainElement(screen.getByRole('alert'))
  })

  it('al escribir más dígitos se reduce a una coincidencia y no la elige sola', async () => {
    const user = userEvent.setup()
    const onSelect = vi.fn()
    render(<Harness onSelect={onSelect} />)
    await search(user, '202')

    await user.type(field(), '301903')

    expect(await options()).toHaveLength(1)
    expect(screen.getByRole('button', { name: /Estudiante 4/ })).toBeInTheDocument()
    expect(scrollArea()?.style.maxHeight).toBe('')
    expect(onSelect).not.toHaveBeenCalled()
  })

  it('las flechas recorren las opciones, dejando a la vista la activa, y vuelven al campo', async () => {
    const user = userEvent.setup()
    render(<Harness />)
    const found = await search(user, '202')
    const scrollIntoView = vi.spyOn(Element.prototype, 'scrollIntoView')

    await user.keyboard('{ArrowDown}'.repeat(found.length + 1))

    expect(found[found.length - 1]).toHaveFocus()
    expect(scrollIntoView).toHaveBeenLastCalledWith({ block: 'nearest' })
    expect(scrollIntoView.mock.contexts.at(-1)).toBe(found[found.length - 1])

    await user.keyboard('{ArrowUp}'.repeat(found.length))
    expect(field()).toHaveFocus()
    expect(panel()).not.toBeNull()
  })

  it('Tab entra a las opciones y sale hacia el siguiente control', async () => {
    const user = userEvent.setup()
    render(<Harness />)
    const found = await search(user, '202')

    await user.tab()
    expect(found[0]).toHaveFocus()

    for (let step = 0; step < found.length; step += 1) await user.tab()

    expect(screen.getByRole('button', { name: 'Siguiente' })).toHaveFocus()
    expect(panel()).toBeNull()
  })

  it('al elegir con Enter se cierra y el foco vuelve al campo', async () => {
    const user = userEvent.setup()
    const onSelect = vi.fn()
    render(<Harness onSelect={onSelect} />)
    await search(user, '202')

    await user.keyboard('{ArrowDown}{ArrowDown}{Enter}')

    expect(onSelect).toHaveBeenCalledWith(STUDENTS[1])
    expect(field()).toHaveValue(STUDENTS[1].cod_sis)
    expect(field()).toHaveFocus()
    expect(panel()).toBeNull()
  })

  it('presionar una opción no le quita el foco al campo antes de que el clic llegue', async () => {
    const user = userEvent.setup()
    const onSelect = vi.fn()
    render(<Harness onSelect={onSelect} />)
    const [first] = await search(user, '202')

    expect(!fireEvent.mouseDown(first)).toBe(true)
    await user.click(first)

    expect(onSelect).toHaveBeenCalledWith(STUDENTS[0])
    expect(panel()).toBeNull()
  })

  it('elegir con toque o ratón le quita el foco al campo para cerrar el teclado del celular', async () => {
    const user = userEvent.setup()
    render(<Harness />)
    const [first] = await search(user, '202')

    await user.click(first)

    expect(field()).toHaveValue(STUDENTS[0].cod_sis)
    expect(field()).not.toHaveFocus()
    expect(document.activeElement).toBe(document.body)
  })

  it('Esc lo cierra, también desde una opción, y vuelve al seguir escribiendo', async () => {
    const user = userEvent.setup()
    render(<Harness />)
    await search(user, '202')

    await user.keyboard('{ArrowDown}{Escape}')
    expect(panel()).toBeNull()
    expect(field()).toHaveFocus()

    await user.keyboard('3')
    expect(await options()).toHaveLength(5)
  })

  it('se cierra al borrar el campo y al salir de él', async () => {
    const user = userEvent.setup()
    render(<Harness />)
    await search(user, '202')

    await user.clear(field())
    expect(panel()).toBeNull()

    await search(user, '202')
    await user.click(document.body)
    expect(panel()).toBeNull()
  })
})
