import { act, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { NETWORK_MESSAGES } from '@/lib/networkMessages'
import { ConnectionStatus } from './ConnectionStatus'

function goTo(online: boolean) {
  vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(online)
  act(() => {
    window.dispatchEvent(new Event(online ? 'online' : 'offline'))
  })
}

afterEach(() => {
  vi.restoreAllMocks()
})

describe('ConnectionStatus', () => {
  it('no muestra nada con conexión', () => {
    render(<ConnectionStatus />)

    expect(screen.queryByRole('status')).not.toBeInTheDocument()
  })

  it('aparece al perder la red y se quita al recuperarla', () => {
    render(<ConnectionStatus />)

    goTo(false)
    expect(screen.getByRole('status')).toHaveTextContent(NETWORK_MESSAGES.offline)

    goTo(true)
    expect(screen.queryByRole('status')).not.toBeInTheDocument()
  })

  it('aparece también si la pantalla se abre ya sin red', () => {
    vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)

    render(<ConnectionStatus />)

    expect(screen.getByRole('status')).toHaveTextContent(NETWORK_MESSAGES.offline)
  })
})
