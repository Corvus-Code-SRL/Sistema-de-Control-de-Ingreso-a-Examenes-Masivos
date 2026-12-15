import { afterEach, describe, expect, it } from 'vitest'
import { blurActiveElement } from './focus'

afterEach(() => {
  document.body.innerHTML = ''
})

describe('blurActiveElement', () => {
  it('quita el foco al campo activo', () => {
    document.body.innerHTML = '<input id="campo" />'
    const input = document.getElementById('campo') as HTMLInputElement
    input.focus()
    expect(input).toHaveFocus()

    blurActiveElement()

    expect(input).not.toHaveFocus()
  })

  it('no falla cuando nada tiene el foco', () => {
    expect(() => blurActiveElement()).not.toThrow()
  })
})
