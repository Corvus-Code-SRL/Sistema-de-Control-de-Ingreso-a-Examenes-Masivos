import { act, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import umssMono from '@/assets/logos/umss-teal.png'
import { BERTO_MESSAGES, BertoGreeting } from './BertoGreeting'

const media = { finePointer: true }

const zone = () => screen.getByTestId('berto-saludo')
const shownMessage = () => BERTO_MESSAGES.find((message) => screen.queryByText(message) !== null)

describe('BertoGreeting — mensajes al acercar el mouse', () => {
  beforeEach(() => {
    media.finePointer = true
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches: query.includes('pointer: fine') && media.finePointer,
      addEventListener: () => undefined,
      removeEventListener: () => undefined
    }))
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('sin el mouse cerca no dice nada', () => {
    render(<BertoGreeting />)

    expect(shownMessage()).toBeUndefined()
  })

  it('al acercar el mouse dice un mensaje', () => {
    render(<BertoGreeting />)

    fireEvent.pointerEnter(zone())

    expect(shownMessage()).toBeDefined()
  })

  it('el globo lleva el logo de la UMSS en una sola tinta', () => {
    const { container } = render(<BertoGreeting />)

    fireEvent.pointerEnter(zone())

    expect(container.querySelector(`img[src="${umssMono}"]`)).not.toBeNull()
  })

  it('al alejar el mouse el mensaje se va', () => {
    vi.useFakeTimers()
    render(<BertoGreeting />)

    fireEvent.pointerEnter(zone())
    fireEvent.pointerLeave(zone())
    act(() => {
      vi.advanceTimersByTime(2000)
    })

    expect(shownMessage()).toBeUndefined()
  })

  it('cada vez que vuelve el mouse dice otra cosa', () => {
    vi.useFakeTimers()
    render(<BertoGreeting />)

    fireEvent.pointerEnter(zone())
    const first = shownMessage()
    fireEvent.pointerLeave(zone())
    act(() => {
      vi.advanceTimersByTime(2000)
    })
    fireEvent.pointerEnter(zone())

    expect(shownMessage()).not.toBe(first)
  })

  it('con pantalla táctil no muestra mensajes', () => {
    media.finePointer = false
    render(<BertoGreeting />)

    fireEvent.pointerEnter(zone())

    expect(shownMessage()).toBeUndefined()
  })
})
