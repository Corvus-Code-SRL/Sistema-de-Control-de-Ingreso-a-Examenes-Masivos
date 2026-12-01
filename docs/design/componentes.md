# Componentes y tamaños de SCIEM

Versión 1.1.0 · Requerimiento RNF-19 · Fuente de verdad: `frontend/src/components/ui/`

## 1. Propósito y alcance

Este documento fija la escala de tamaños de los controles (botones, campos y selectores) y qué componente usar en
cada caso. Complementa a [`sistema-de-color.md`](sistema-de-color.md), que rige los colores. Aplica a toda la
aplicación React (`frontend/`).

La regla de fondo es una: **la altura de un control la decide su primitiva de `components/ui`, no la pantalla.**
Una vista que necesita otro tamaño elige otra `size` de la primitiva; nunca escribe `h-11`, `!h-10` o similares.

## 2. Escala de controles

El punto de corte es `md` (768 px), el mismo de la pantalla de ingreso ([`rnf-02/cambios-al-diseno.md`](rnf-02/cambios-al-diseno.md)).
En el celular los controles miden al menos 40 px, por encima del mínimo táctil de 24 px de WCAG 2.2 (criterio 2.5.8),
y los principales llegan a 48 px; en escritorio se compactan.

| `size` | Celular | Escritorio | Uso |
|---|---|---|---|
| `default` | 48 px | 40 px | Campos de texto, selectores y botones de formulario o de la acción principal de una tarjeta. |
| `sm` | 40 px | 32 px | Acciones dentro de filas de tablas y tarjetas, «Actualizar», paginación, barra superior. |
| `xs` | 32 px | 24 px | Chips y cierre de avisos. |
| `lg` | 48 px | 48 px | La acción destacada de una pantalla (registrar un ingreso, rectificar, finalizar un examen). Negrita e icono de 20 px. |
| `icon` | 48 px | 40 px | Botón solo con icono al lado de un campo. |
| `icon-sm` | 40 px | 32 px | Botón solo con icono en filas, encabezados, barra superior (`h-topbar` mide 40 px) y diálogos. |
| `icon-xs` | 32 px | 24 px | Cerrar un chip o un aviso. |

Los campos siguen la misma escala que el botón `default`: `Input`, `InputGroup`, `SelectTrigger`, `FormSelect`,
`SearchableSelect`, `DatePicker` y `NumberInput` miden 48 px en el celular y 40 px en escritorio. `SelectTrigger` acepta
`size="sm"` (40/32 px) para filtros dentro de una tabla.

### 2.1. Texto dentro de los controles

- Campos y selectores: 16 px en el celular y 14 px en escritorio (`text-base md:text-sm`). Con menos de 16 px,
  Safari en iPhone acerca la página al tocar el campo.
- Botones: 14 px (`text-sm`); `xs` usa 12 px. Un botón no baja a `text-xs` para entrar en un espacio: se usa una
  `size` menor o se deja que el texto pase a dos líneas (sección 4).

### 2.2. Iconos dentro de los controles

La primitiva fija el tamaño del icono si el icono no trae uno: 16 px en `default` y `sm`, 12 px en `xs`, 20 px en
`lg`. No hace falta escribir `size-4` en cada icono de un botón.

## 3. Qué componente usar

| Necesidad | Componente | Dónde |
|---|---|---|
| Botón o enlace con forma de botón | `Button` (con `asChild` para un `Link`) | `components/ui/button.tsx` |
| Campo de texto | `Input` | `components/ui/input.tsx` |
| Buscar en un listado (con lupa) | `SearchInput` | `components/common/SearchInput.tsx` |
| Número que se puede subir o bajar | `NumberInput` | `components/common/NumberInput.tsx` |
| Casilla de verificación | `Checkbox` | `components/ui/checkbox.tsx` |
| Fecha | `DatePicker` (`DD/MM/AAAA` y calendario propio) | `components/common/DatePicker.tsx` |
| Campo con icono o botón adentro | `InputGroup` | `components/ui/input-group.tsx` |
| Contraseña | `PasswordInput` | `components/common/PasswordInput.tsx` |
| Elegir de una lista corta en un formulario | `FormSelect` | `components/common/FormSelect.tsx` |
| Elegir de una lista larga, con búsqueda | `SearchableSelect` | `components/common/SearchableSelect.tsx` |
| Selector armado a mano (grupos, ítems deshabilitados) | `Select` + `SelectTrigger` + `SelectContent` | `components/ui/select.tsx` |
| Valor que se muestra con forma de campo pero no se edita | `ReadOnlyField` | `components/common/ReadOnlyField.tsx` |

`FormSelect` es el selector por defecto. No se usa `<select>` del navegador: su lista no sigue el diseño ni el tema.
La hora se elige con tres `FormSelect` (hora, minutos y AM/PM).

### 3.1. Cómo se abre una lista

Igual en celular y escritorio: un desplegable **debajo del campo** (`position="popper"`, alineado al inicio).

- **Ancho:** exactamente el del campo. Por eso en un formulario el campo ocupa todo el ancho (`w-full`); un campo
  angosto da una lista angosta. `SearchableSelect` sigue la misma regla.
- **Alto:** hasta el 60 % de la pantalla, sin pasar del espacio disponible; el resto se recorre con desplazamiento.
- **Sin lugar abajo:** si la lista no cabe debajo del campo, se abre hacia arriba.
- **Opciones:** 36 px de alto en el celular y 32 px en escritorio, por encima del mínimo táctil de 24 px de
  WCAG 2.2. Un texto largo salta de línea, sin cortarse ni salirse, y el check queda junto a la primera línea.
- **Desplazamiento:** el nativo, con la barra fina `sciem-scroll-thin` (6 px, o `thin` en Firefox) y los colores
  de los tokens en ambos temas. No hay botones de desplazamiento. En el celular, el sistema puede mostrar la barra
  solo mientras se desliza.
- **Flecha:** cerrado apunta hacia abajo; al abrir gira hacia arriba (200 ms), se abra la lista hacia abajo o hacia
  arriba.
- **Movimiento:** fundido y un desplazamiento corto desde el campo. Con «reducir movimiento» no hay animación ni
  giro animado.

La flecha y el movimiento viven en `components/ui/dropdown.tsx` (`DropdownChevron`, `DROPDOWN_MOTION`). Un desplegable nuevo los usa en vez de definir los suyos.

Es el comportamiento por defecto de `SelectContent`; no se configura por pantalla ni se usa
`position="item-aligned"`.

### 3.2. Etiquetas

- Etiqueta, control y ayuda o error van juntos con `FormField`. No se ponen sueltos dentro de una `Card`: la
  separación propia de la tarjeta (16 px) despega la etiqueta de su campo.

### 3.3. Campos numéricos (`NumberInput`)

| Ancho | Cómo se ve | Cómo se ajusta |
|---|---|---|
| Menos de 768 px | Botones − y + dentro del campo, con su alto; el número y el sufijo juntos en el centro («30 lugares»). | Botones o teclado numérico. |
| 768 px o más | Campo normal: número a la izquierda, sufijo a la derecha y, al final, un stepper vertical con ▲ y ▼. | Escribiendo, con el stepper o con las flechas arriba y abajo del teclado. |

El cambio es solo de CSS (`md:hidden` en los botones del celular, `hidden md:flex` en el stepper); no se consulta el
ancho desde JavaScript. El sufijo («min», «lugares») es opcional. Los controles nativos del navegador (las flechitas
de `type="number"`) quedan siempre ocultos: el único stepper es el del sistema.

**Stepper de escritorio.** Es una cápsula fina de 20 × 28 px, con la forma del control nativo pero con los tokens
del sistema: borde `border-input`, fondo `field`, radio `md`, ▲ arriba y ▼ abajo separados por una línea. Va dentro del
campo, centrada en su alto y después del sufijo, a 6 px del borde derecho.

Cada mitad mide 14 px de alto: menos que el mínimo de 24 px de WCAG 2.2 (2.5.8). Se acepta porque es un atajo de
escritorio y lo mismo se logra con un control que sí cumple, el propio campo (se escribe el número o se usan las
flechas del teclado). En el celular, donde el toque es la única vía, están − y + con la escala completa.

| Estado | Cómo se ve |
|---|---|
| Reposo | Chevron de 12 px (trazo 2,5) en `text-muted-foreground`. |
| Puntero encima | Fondo `muted` y el chevron en `foreground`. |
| Foco con teclado | Fondo `muted` y anillo `focus` hacia adentro del botón. |
| En el límite (`aria-disabled`) | Atenuado al 40 %, sin hover y con cursor «no permitido»; el botón sigue en el orden de tabulación. |
| Campo deshabilitado o de solo lectura | Botones `disabled`; el campo entero se atenúa como los demás. |

- Los botones se llaman «Aumentar <dato>» y «Disminuir <dato>» (propiedad `label`), igual que − y + en el celular.
- **Mantener presionado** repite el paso: da uno al presionar, espera 400 ms y repite cada 80 ms hasta soltar, salir
  del botón o llegar al límite.
- Con el ratón, el foco se queda en el campo: las flechas del teclado siguen valiendo después de hacer clic. Con
  teclado (Enter o Espacio sobre el botón) da un solo paso.
- En el celular no hay stepper: se conservan − y + con la escala de los botones.

- Ni los botones ni las flechas del teclado pasan de `min` ni de `max`; en el límite el botón queda atenuado.
- Lo que se **escribe** no se corrige: fuera de rango, el campo se marca inválido y decide la validación del
  formulario. Vacío se queda vacío.
- En el celular abre el teclado numérico (`inputMode="numeric"`).
- Propiedades: `value`, `onValueChange(texto)`, `label` (nombra los botones), `min`, `max`, `step` y `suffix`.
- Para un número que no se ajusta de a pasos (código SIS, CI) se usa `Input` con `inputMode="numeric"`.

### 3.4. Fecha (`DatePicker`)

El valor es `AAAA-MM-DD`; en pantalla se lee `DD/MM/AAAA`. No se usa `type="date"`: su calendario es el del
navegador y no sigue el diseño ni el tema.

**Campo.** Es un campo de texto con el botón de calendario dentro. Se escribe con teclado numérico y las barras se
ponen solas («1/» completa «01»); también acepta pegar `AAAA-MM-DD`. Mientras la fecha está incompleta o no existe,
el valor es vacío. Se marca inválido si no existe (31/02/2026), si al salir quedó incompleta o si está fuera de
`min` y `max`; en este último caso el valor se entrega igual y decide la validación del formulario.

**Panel.** Se abre con el botón o con Alt + flecha abajo, debajo del campo y alineado a su borde derecho; se voltea
si no cabe. Usa el mismo movimiento que los selects. Su ancho acompaña al del campo:

| Ancho del campo | Escritorio | Celular |
|---|---|---|
| Menor que el mínimo | 240 px, alineado a la derecha | 260 px, alineado a la derecha |
| Entre el mínimo y 280 px | El del campo | El del campo |
| Mayor que 280 px | 280 px, pegado al borde derecho | El del campo |

El tamaño por defecto, 280 px, es el del calendario del navegador. Por debajo de los mínimos no entran los siete días
con un área cómoda de tocar.

**Alto: el calendario nunca tiene barra de desplazamiento.** Con él abierto, la página tampoco se desplaza (como
en los selects). Se adapta al alto de la ventana (clases `sciem-calendar*` en `index.css`):

| Alto de la ventana | Comportamiento |
|---|---|
| 760 px o más | Junto al campo, con su aire normal. Los días se achican solo si falta espacio. |
| 640 a 759 px | Junto al campo, con menos márgenes y días más bajos (nunca menos de 24 px). |
| Menos de 640 px (celular apaisado) | Centrado en la pantalla, con velo: junto al campo no cabría. |

**Años:** se pueden escribir y elegir fechas de 1900 a 2100 (`FIRST_DATE`, `LAST_DATE`); fuera de eso el campo se
marca inválido. Una flecha se apaga solo si no queda ninguna fecha permitida en esa dirección.

| Parte | Diseño | Medida (celular / escritorio) |
|---|---|---|
| Título «diciembre 2026» | Botón `ghost`; abre la elección de mes y año | `sm`: 40 / 32 px |
| Flechas de mes (o de año) | Botón `ghost`; deshabilitadas si no hay fechas permitidas | `icon-sm`: 40 / 32 px |
| Días | Seis semanas de lunes a domingo | Celda de 36 / 32 px de alto |
| Día elegido | Fondo `primary` | — |
| Hoy | Borde `primary` | — |
| Otro mes · fuera de rango | Atenuado · atenuado y sin selección | — |
| «Borrar» y «Hoy» | Botón `ghost`; «Hoy» se deshabilita si hoy está fuera de rango | `sm` |

**Teclado en el calendario:** flechas por día y por semana; Inicio y Fin de la semana; RePág y AvPág por mes (con
Mayús, por año); Enter o Espacio eligen; Esc cierra y devuelve el foco.

**Propiedades:** `value`, `onChange(texto)`, `min`, `max`, `disabled`, `required`, `aria-invalid` y las del campo.
Las fechas se calculan con `lib/calendarDate.ts`, sin zona horaria.

## 4. Casos especiales permitidos

- **Botón con texto de dos líneas** (por ejemplo, la barra de acciones de la distribución en el celular): crece con
  el texto sin bajar de la escala, con `h-auto min-h-12 whitespace-normal md:min-h-10`.
- **Control invisible**: si un control nativo va encima de un contenido propio, usa las mismas medidas y el mismo
  foco que `Input`, y el control lleva `opacity-0`.
- **Ancho**: la pantalla sí decide el ancho de un control (`w-full sm:w-64`), con la escala de Tailwind y
  ocupando todo el ancho en el celular. Un ancho fijo en píxeles sin prefijo (`w-[200px]`) desborda en pantallas
  chicas.

## 5. Verificación

`frontend/src/designSizes.test.ts` falla si una pantalla:

1. fija la altura de un `Button`, `Input`, `InputGroup`, `FormSelect`, `SelectTrigger`, `SearchableSelect` o
   `DatePicker` con una clase `h-*` o `min-h-*` (salvo el patrón de dos líneas de la sección 4);
2. usa un `<select>` crudo;
3. usa un `<input>` crudo que no sea de archivo, casilla, radio, oculto o el control invisible de un campo compuesto;
4. usa un campo `type="date"` o `datetime-local` en vez de `DatePicker`;
5. abre un `Select` con `position="item-aligned"`;
6. pone una lupa con `absolute` sobre un campo en vez de usar `SearchInput`.

El fallo indica archivo, línea y clase. Las pruebas no ven cómo se dibuja una lista: la revisión visual recorre
las vistas del menú de los tres roles, en ancho de celular y de escritorio y en los temas claro y oscuro,
**abriendo los selects**, no solo con la pantalla en reposo.

### 3.5. Buscador (`SearchInput`)

Un `InputGroup` con la lupa como addon: queda dentro del flujo, así que siempre está centrada en el campo, aunque la
fila de filtros sea más alta (por ejemplo, junto a fechas con etiqueta visible). `className` va al grupo, donde se fija
el ancho (`w-full sm:w-96`); el resto de las propiedades va al `input`. `type="search"` donde el campo filtra un
listado. Todo campo con lupa usa este componente; no se dibuja la lupa con `absolute`.

### 3.6. Filas de filtros

- Si algunos campos llevan etiqueta visible y otros no, la fila alinea por abajo (`items-end`): los campos comparten
  la misma línea aunque las etiquetas no.
- **Desde** y **Hasta** van siempre juntas en la misma fila, también en el celular (dos columnas).
- Con muchos filtros, la fila se parte en dos antes de recortar textos: un selector no muestra «Todas la…».

## 6. Pendientes

Fase 3 (patrón de vistas), vistos en la revisión visual del 01/12:

- **`IncidentsPage`, «Ordenar por»:** en el celular, la etiqueta va arriba y el selector ocupa todo el ancho. Hoy
  van en la misma fila.
- **Tablas sin versión de celular:** «Mis auxiliares» y «Catálogo de materias» cortan columnas a 390 px.

Pruebas que superan el límite de 5 s cuando corre la suite completa (pasan al correrlas solas; revisar al cierre de
RNF-19 si conviene subirles el tiempo o aligerarlas):

- `src/features/incidents/pages/ReportIncidentPage.test.tsx` › «Reportar incidencia desde el menú (HU-042)» ›
  «envía el reporte, muestra el aviso y cuenta «2 incidencias» sin tocar rutas de HU-057».
- `src/features/exams/components/ExamForm.test.tsx` › «ExamForm - hora» › «permite elegir hora y minutos en formato
  AM/PM».
- `src/features/exams/pages/FinishExamsPage.test.tsx` › «HU-047 · Terminar examen» › «permite cancelar una
  ampliación y muestra el 422 de ambiente al volver a intentar».
- `src/features/reports/security/pages/AuditLogReportPage.exports.test.tsx` › «AuditLogReportPage — pruebas
  complementarias» › «exporta excel sin limitar los registros a la pagina actual».
- `src/app/router/AppRouter.passwordChange.test.tsx` › «pantalla «Cambiar contraseña»» › «tras cambiarla, el
  login con la contraseña nueva entra directo, sin volver a pedir el cambio».

## 7. Historial de cambios

| Versión | Fecha | Requerimiento | Cambio |
|---|---|---|---|
| 1.0.0 | 2026-11-30 | RNF-19 | Escala de controles 48/40 · 40/32 · 32/24 · 48 en las primitivas, `Select` abre debajo del campo con su mismo ancho, `DatePicker` con calendario propio, se agregan `NumberInput` y `Checkbox`, se quitan las alturas escritas a mano en las pantallas y se agrega `designSizes.test.ts`. |
| 1.1.0 | 2026-12-01 | RNF-19 | `NumberInput`: stepper fino (▲ ▼) en escritorio con repetición al mantener presionado, y número y sufijo juntos en el celular. Se agrega `SearchInput` y lo usan los 13 buscadores; filas de filtros de Bitácora y su reporte alineadas y sin recortes; guardián de lupas. |
