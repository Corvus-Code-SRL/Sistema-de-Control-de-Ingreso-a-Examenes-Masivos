import { render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { makeLateEntryVerification } from '@/test/lateEntryFixtures'
import { VerificationResult } from './VerificationResult'

function stubReducedMotion(reduced: boolean) {
  vi.stubGlobal(
    'matchMedia',
    vi.fn((query: string) => ({
      matches: reduced && query === '(prefers-reduced-motion: reduce)',
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }))
  )
}

function renderResult() {
  return render(
    <VerificationResult
      result={makeLateEntryVerification()}
      busy={false}
      onConfirm={vi.fn()}
      onReject={vi.fn()}
      onNext={vi.fn()}
    />
  )
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('VerificationResult: baja hasta los botones al aparecer', () => {
  it('desplaza suavemente hasta el final de la tarjeta, donde está «Aceptar ingreso»', () => {
    stubReducedMotion(false)
    const scroll = vi.spyOn(Element.prototype, 'scrollIntoView')

    const { container } = renderResult()

    expect(scroll).toHaveBeenCalledTimes(1)
    expect(scroll).toHaveBeenCalledWith({ behavior: 'smooth', block: 'end' })
    expect(scroll.mock.contexts[0]).toBe(container.querySelector('section'))
    expect(container.querySelector('section')).toContainElement(screen.getByRole('button', { name: 'Aceptar ingreso' }))
  })

  it('con prefers-reduced-motion el salto es inmediato', () => {
    stubReducedMotion(true)
    const scroll = vi.spyOn(Element.prototype, 'scrollIntoView')

    renderResult()

    expect(scroll).toHaveBeenCalledWith({ behavior: 'auto', block: 'end' })
  })

  it('no vuelve a desplazarse cuando el mismo resultado se vuelve a pintar', () => {
    stubReducedMotion(false)
    const scroll = vi.spyOn(Element.prototype, 'scrollIntoView')

    const { rerender } = renderResult()
    rerender(
      <VerificationResult
        result={makeLateEntryVerification()}
        busy
        onConfirm={vi.fn()}
        onReject={vi.fn()}
        onNext={vi.fn()}
      />
    )

    expect(scroll).toHaveBeenCalledTimes(1)
  })
})
