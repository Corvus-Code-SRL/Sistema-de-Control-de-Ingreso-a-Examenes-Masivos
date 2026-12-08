# Estilo de código frontend

Este estándar se aplica a la SPA React y TypeScript de `frontend/`.

## Organización

| Directorio de `frontend/src/` | Responsabilidad |
| --- | --- |
| [`components/ui/`](../../frontend/src/components/ui/) | Primitivas shadcn/ui adaptadas a SCIEM. |
| [`components/layout/`](../../frontend/src/components/layout/) | Estructuras de pantalla, encabezados y navegación. |
| [`components/common/`](../../frontend/src/components/common/) | Componentes reutilizables de propósito general. |
| [`features/`](../../frontend/src/features/) | Funcionalidades con `components/`, `pages/`, `services/`, `hooks/` y `types/` propios cuando se necesitan. |
| [`app/`](../../frontend/src/app/) | Arranque, proveedores globales y rutas con su protección. |
| [`lib/`](../../frontend/src/lib/), `hooks/`, `types/` | Utilidades, hooks y tipos compartidos. |
| [`config/`](../../frontend/src/config/), [`test/`](../../frontend/src/test/), `assets/` | Configuración de entorno, utilidades y datos de pruebas, y recursos visuales. |

- Cada funcionalidad expone su API pública a través de `index.ts`. Importe desde esa entrada cuando un feature necesite a otro. Se prohíben los imports de sus rutas internas.
- Use el alias `@/*` para `src/*`, definido en [tsconfig.json](../../frontend/tsconfig.json).
- Haga todas las llamadas HTTP mediante [el cliente común](../../frontend/src/lib/api-client.ts). Se prohíbe usar `fetch` directamente desde un feature.
- Centralice la lectura de `import.meta.env` en [config/env.ts](../../frontend/src/config/env.ts).
- Mantenga separados `risk-center/academic` y `risk-center/admission`, incluidas las referencias entre ambos contextos.

## TypeScript y nombres

Use `.tsx` si el archivo contiene JSX, por ejemplo `Button.tsx`, `StudentTable.tsx`, `DashboardPage.tsx` y `App.tsx`. Use `.ts` si carece de JSX, por ejemplo `studentService.ts`, `validators.ts`, `permissions.ts` y `student.types.ts`.

| Elemento | Convención | Ejemplo |
| --- | --- | --- |
| Componentes | `PascalCase.tsx` | `StudentTable.tsx` |
| Páginas | `NombrePage.tsx` | `StudentsPage.tsx` |
| Hooks | `useNombre.ts` | `useStudents.ts` |
| Servicios | `nombreService.ts` | `studentService.ts` |
| Tipos específicos | `nombre.types.ts` | `student.types.ts` |

Mantenga la comprobación estricta de TypeScript. Se prohíben `any`, `@ts-ignore` y `@ts-nocheck`.

## Componentes y tamaños

- Consulte el [inventario de componentes](../design/componentes.md#37-inventario-de-componentes) antes de crear una primitiva o escribir HTML crudo. Use las primitivas de `components/ui/` y los controles compartidos de `components/common/`. Si necesita incorporar una primitiva shadcn/ui, el proyecto dispone de `npm run shadcn -- add <componente>` desde `frontend/`.
- Deje que la primitiva determine la altura de botones, campos y selectores mediante `size`. Una pantalla puede fijar el ancho con la escala adaptable de Tailwind. Mantenga las [excepciones documentadas](../design/componentes.md#4-casos-especiales-permitidos), como el botón de dos líneas con `h-auto min-h-12 whitespace-normal md:min-h-10`.
- Use `FormSelect` por defecto, `SearchableSelect` para listas largas con búsqueda, `SearchInput` para búsquedas con lupa y `DatePicker` para fechas. Mantenga etiqueta, control y ayuda o error juntos con `FormField`. Use el desplegable `popper` de las primitivas y su comportamiento compartido.
- Use iconos de Lucide con la [escala documentada](../design/componentes.md#38-iconos). Un botón de solo icono lleva `aria-label`. Mantenga el foco visible y respete la preferencia de movimiento reducido.
- La [especificación de componentes](../design/componentes.md) conserva la escala completa, los casos especiales, las comprobaciones de controles crudos y el comportamiento por tamaño de pantalla. Aplique sus reglas también en los temas claro y oscuro.

## Color, estados y temas

- Use únicamente las utilidades de los tokens de [index.css](../../frontend/src/index.css). La paleta `--sciem-*` contiene los valores, la capa semántica los asigna a shadcn/ui y `@theme inline` los expone como utilidades. En componentes, páginas y clases CSS quedan prohibidos los colores literales, `white`, `black` y la paleta predeterminada de Tailwind. Los dos `theme-color` de `index.html` replican el fondo de la aplicación según la excepción documentada.
- Reserve el teal para acciones y selección, y el ámbar para advertencias, pendientes y contadores. Use las variantes de cada estado según su función. Ejemplos del sistema: `border-warn-border bg-warn-soft text-warn-fg` para un aviso y `bg-danger-solid text-on-solid` para un relleno de error. Use `text-brand-fg` para texto de marca y `text-muted-foreground` para texto atenuado.
- Reutilice los tokens antes de agregar otro. Cuando cambie uno, sincronice [sciem-tokens.css](../design/sciem-tokens.css), las tablas del sistema de color y [los pares de contraste](../../frontend/src/test/designTokens.ts) cuando corresponda. El [procedimiento de cambios](../design/sistema-de-color.md#313-cómo-agregar-o-cambiar-un-token) indica los pasos por capa y las comprobaciones.

## Verificación de interfaz

Use las comprobaciones existentes de [tamaños y componentes](../../frontend/src/designSizes.test.ts), [documentación de diseño](../../frontend/src/designDocs.test.ts), [tokens](../../frontend/src/designTokens.test.ts) y [contraste](../../frontend/src/designContrast.test.ts). En la revisión visual, recorra las vistas de los tres roles en móvil y escritorio, en ambos temas, con los desplegables abiertos. Consulte la [guía de desarrollo](development-guidelines.md#revisión-antes-de-un-pr) para las validaciones del PR.

## Fuentes

- `AGENTS.md` y `CLAUDE.md` aportan las reglas de módulos, imports, cliente HTTP, TypeScript y reutilización de primitivas.
- Las secciones [Frontend](../architecture/overview.md#2-frontend) y [Estándar TypeScript](../architecture/overview.md#8-estándar-typescript) describen el árbol y los ejemplos de nombres.
- [Componentes y tamaños](../design/componentes.md) y [Sistema de color](../design/sistema-de-color.md) conservan las especificaciones de diseño de RNF-19.
