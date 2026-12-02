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

  it('no hay campos crudos: solo archivos, casillas, ocultos y el control invisible de un campo compuesto', () => {
    const allowed = /type="(?:file|checkbox|hidden)"|\bopacity-0\b/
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

// Excepciones con nombre: cada una dice por qué la primitiva no sirve.
const RAW_TABLE_ALLOWED = new Set(['EligibleListCurrentTable.tsx']) // encabezado fijo dentro de su propio scroll
const RAW_LABEL_ALLOWED = new Set([
  // El <label> envuelve una tarjeta completa con su casilla o radio: toda la tarjeta es el área táctil.
  'RoleOptions.tsx',
  'AssignAssistantModal.tsx',
  'AdditionalCareersField.tsx',
  'ExamAmbientesForm.tsx',
  'SisCodeStep.tsx',
  'InvitationDetailPanel.tsx',
  'ReportIncidentDialog.tsx',
])

const baseName = (file: string) => file.split(/[\\/]/).pop() ?? file
const occurrences = (files: typeof sources, pattern: RegExp, allowed: Set<string> = new Set()) =>
  files
    .filter(({ file }) => !allowed.has(baseName(file)))
    .flatMap(({ file, text }) => [...text.matchAll(pattern)].map((match) => `${file}:${lineOf(text, match.index ?? 0)}`))

describe('primitivas en lugar de HTML crudo', () => {
  it('las tablas usan Table (salvo la de encabezado fijo)', () => {
    expect(occurrences(screens, /<table\b/g, RAW_TABLE_ALLOWED)).toEqual([])
  })

  it('los indicadores de carga usan Spinner: ningún animate-spin fuera de components/ui', () => {
    expect(occurrences(screens, /\banimate-spin\b/g)).toEqual([])
  })

  it('las opciones únicas usan RadioGroup: ningún <input type="radio">', () => {
    expect(occurrences(screens, /<input\b[^>]*type="radio"/g)).toEqual([])
  })

  it('las etiquetas usan Label (salvo las que envuelven una tarjeta completa)', () => {
    expect(occurrences(screens, /<label\b/g, RAW_LABEL_ALLOWED)).toEqual([])
  })

  it('ningún token de texto se usa como fondo', () => {
    // `subtle` y `muted-foreground` son colores de texto: como fondo no cumplen el contraste en uno de los temas.
    expect(occurrences(sources, /\bbg-(?:subtle|muted-foreground)\b/g)).toEqual([])
  })
})

// Escala de iconos (componentes.md §3.8): 12, 14, 16 y 20 px, y 24 para el icono ilustrativo de un círculo de 48.
const ICON_SCALE = new Set(['size-3', 'size-3.5', 'size-4', 'size-5', 'size-6'])
// Pendiente (§6): el estado vacío hecho a mano de la lista de controles, hasta que pase a EmptyState.
const ICON_SIZE_ALLOWED = new Set(['OpenEntryControlsPage.tsx'])

const lucideNames = (text: string) =>
  [...text.matchAll(/import\s*\{([^}]*)\}\s*from\s*'lucide-react'/g)].flatMap((match) =>
    match[1]
      .split(',')
      .map((name) => name.trim().split(/\s+as\s+/).pop() ?? '')
      .filter((name) => /^[A-Z]\w*$/.test(name))
  )

describe('iconos', () => {
  it('todos los iconos son de Lucide: ningún <svg> dibujado a mano', () => {
    expect(occurrences(sources, /<svg\b/g)).toEqual([])
  })

  it('los iconos de las pantallas usan la escala 12/14/16/20 (y 24 ilustrativo)', () => {
    const offenders = screens
      .filter(({ file }) => !ICON_SIZE_ALLOWED.has(baseName(file)))
      .flatMap(({ file, text }) => {
        const names = lucideNames(text)
        if (names.length === 0) return []
        const icon = new RegExp(`<(${names.join('|')})\\b[^>]*?className=(?:"([^"]*)"|\\{cn\\(\\s*'([^']*)')`, 'g')

        return [...text.matchAll(icon)].flatMap((match) => {
          const sizes = (match[2] ?? match[3] ?? '').match(/(?:^|\s)(?:[a-z0-9@-]+:)*size-\S+/g) ?? []
          const outside = sizes.map((size) => size.trim().split(':').pop() ?? '').filter((size) => !ICON_SCALE.has(size))

          return outside.length > 0 ? [`${file}:${lineOf(text, match.index ?? 0)}  <${match[1]}> ${outside.join(' ')}`] : []
        })
      })

    expect(offenders).toEqual([])
  })
})
