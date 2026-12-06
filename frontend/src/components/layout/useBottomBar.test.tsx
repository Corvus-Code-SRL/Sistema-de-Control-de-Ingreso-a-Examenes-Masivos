import { render } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { BOTTOM_BAR_OFFSET, useBottomBar } from './useBottomBar'

function Bar({ position }: { position: 'fixed' | 'static' }) {
  const ref = useBottomBar<HTMLDivElement>()
  return <div ref={ref} style={{ position }}>Acciones</div>
}

const offset = () => document.documentElement.style.getPropertyValue(BOTTOM_BAR_OFFSET)

describe('barras fijas al pie', () => {
  afterEach(() => vi.restoreAllMocks())

  it('publica el alto de la barra fija mientras está montada', () => {
    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(76)
    const view = render(<Bar position="fixed" />)
    expect(offset()).toBe('76px')
    view.unmount()
    expect(offset()).toBe('')
  })

  it('no desplaza nada cuando la barra está en el flujo de la página', () => {
    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(76)
    render(<Bar position="static" />)
    expect(offset()).toBe('')
  })
})
