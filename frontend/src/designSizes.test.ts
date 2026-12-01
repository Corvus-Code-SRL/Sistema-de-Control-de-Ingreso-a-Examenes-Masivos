import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'
import { frontendPath } from '@/test/designTokens'

/**
 * Guardián de la escala de controles (RNF-19, `docs/design/componentes.md`): la altura de botones, campos y
 * selectores la fijan las primitivas de `components/ui`, no cada pantalla. Si una vista necesita otro tamaño,
 * usa la prop `size` de la primitiva.
 */

const SRC = frontendPath('src')
const UI = join('components', 'ui')

function sourceFiles(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name)

    if (entry.isDirectory()) return path === join(SRC, 'test') ? [] : sourceFiles(path)

    return /\.tsx$/.test(entry.name) && !/\.test\.tsx$/.test(entry.name) ? [path] : []
  })
}

// Los comentarios se vacían (conservando los saltos de línea) para que un ejemplo en la documentación no cuente.
const blankComments = (text: string) =>
  text.replace(/\/\*[\s\S]*?\*\/|(?<![:'"`])\/\/[^\n]*/g, (comment) => comment.replace(/[^\n]/g, ' '))
const sources = sourceFiles(SRC).map((path) => ({ file: relative(SRC, path), text: blankComments(readFileSync(path, 'utf8')) }))
const screens = sources.filter(({ file }) => !file.startsWith(UI))

const lineOf = (text: string, index: number) => text.slice(0, index).split('\n').length

const CONTROLS = 'Button|Input|InputGroup|FormSelect|SelectTrigger|SearchableSelect|DatePicker|NumberInput'
// La primera cadena de clases de la etiqueta: className="…", className={cn('…'…)} o className={`…`}.
const CONTROL_CLASSES = new RegExp(
  `<(${CONTROLS})\\b[^<]*?className=(?:"([^"]*)"|\\{cn\\(\\s*'([^']*)'|\\{\`([^\`]*)\`)`,
  'g'
)
const FIXED_HEIGHT = /(?:^|\s)(?:[a-z0-9@-]+:)*!?(?:min-)?h-(?:\d+(?:\.\d+)?|\[[^\]]+\])(?=\s|$)/g
// Botón de varias líneas: crece con el texto sin bajar del alto de la escala.
const MULTILINE = /^h-auto min-h-12 .*md:min-h-10/

describe('escala de controles en las pantallas', () => {
  it('ninguna pantalla fija a mano la altura de un botón, campo o selector', () => {
    const offenders = screens.flatMap(({ file, text }) =>
      [...text.matchAll(CONTROL_CLASSES)].flatMap((match) => {
        const classes = (match[2] ?? match[3] ?? match[4] ?? '').trim()
        if (MULTILINE.test(classes)) return []
        const heights = classes.match(FIXED_HEIGHT)

        return heights ? [`${file}:${lineOf(text, match.index ?? 0)}  <${match[1]}> ${heights.join(' ').trim()}`] : []
      })
    )

    expect(offenders).toEqual([])
  })

  it('no hay <select> del navegador: las listas usan FormSelect o Select', () => {
    const offenders = screens.flatMap(({ file, text }) =>
      [...text.matchAll(/<select\b/g)].map((match) => `${file}:${lineOf(text, match.index ?? 0)}`)
    )

    expect(offenders).toEqual([])
  })

  it('no hay campos de texto crudos: solo archivos, casillas y el control invisible de un campo compuesto', () => {
    const allowed = /type="(?:file|checkbox|radio|hidden)"|\bopacity-0\b/
    const offenders = screens.flatMap(({ file, text }) =>
      [...text.matchAll(/<input\b[\s\S]*?\/>/g)]
        .filter((match) => !allowed.test(match[0]))
        .map((match) => `${file}:${lineOf(text, match.index ?? 0)}`)
    )

    expect(offenders).toEqual([])
  })

  it('las fechas usan DatePicker: ningún campo con el calendario del navegador', () => {
    const offenders = screens.flatMap(({ file, text }) =>
      [...text.matchAll(/type="(?:date|datetime-local)"/g)].map((match) => `${file}:${lineOf(text, match.index ?? 0)}`)
    )

    expect(offenders).toEqual([])
  })

  it('los buscadores usan SearchInput: ninguna lupa posicionada a mano sobre un campo', () => {
    // Una lupa `absolute top-1/2` se descentra cuando la fila es más alta que el campo (p. ej. junto a fechas con etiqueta).
    const offenders = screens.flatMap(({ file, text }) =>
      [...text.matchAll(/<Search\b[^>]*\babsolute\b/g)].map((match) => `${file}:${lineOf(text, match.index ?? 0)}`)
    )

    expect(offenders).toEqual([])
  })

  it('las listas de Select se abren bajo el campo (popper), nunca encima de él', () => {
    expect(sources.filter(({ text }) => /position="item-aligned"/.test(text)).map(({ file }) => file)).toEqual([])
  })
})
