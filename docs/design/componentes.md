# Componentes y tamaños de SCIEM

Versión 1.3.3 · Requerimiento RNF-19 · Fuente de verdad: `frontend/src/components/ui/`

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
| `icon-float` | 44 px | 44 px | Botón redondo que flota solo sobre la página (el cronómetro plegado). |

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

**Restablecer desde fuera:** al limpiar un formulario o unos filtros se cambia `resetKey`. Con una fecha escrita a
medias el valor ya era vacío, así que `value` solo no basta para borrar el texto.

**Propiedades:** `value`, `onChange(texto)`, `resetKey`, `min`, `max`, `disabled`, `required`, `aria-invalid` y las del campo.
Las fechas se calculan con `lib/calendarDate.ts`, sin zona horaria.

## 4. Casos especiales permitidos

- **Botón con texto de dos líneas** (por ejemplo, la barra de acciones de la distribución en el celular): crece con
  el texto sin bajar de la escala, con `h-auto min-h-12 whitespace-normal md:min-h-10`.
- **Control invisible**: si un control nativo va encima de un contenido propio, usa las mismas medidas y el mismo
  foco que `Input`, y el control lleva `opacity-0`.
- **Ancho**: la pantalla sí decide el ancho de un control (`w-full sm:w-64`), con la escala de Tailwind y
  ocupando todo el ancho en el celular. Un ancho fijo en píxeles sin prefijo (`w-[200px]`) desborda en pantallas
  chicas.
- **`flex-1` en una columna**: un control dentro de una fila que en el celular pasa a columna (`flex flex-col
  sm:flex-row`) lleva `sm:flex-1`, nunca `flex-1`. En una columna, `flex-1` vuelve 0 su alto base y anula el de la
  primitiva: el buscador de Rectificar registro medía 30 px en vez de 48.

## 5. Verificación

`frontend/src/designSizes.test.ts` falla si una pantalla:

1. fija la altura de un `Button`, `Input`, `InputGroup`, `FormSelect`, `SelectTrigger`, `SearchableSelect` o
   `DatePicker` con una clase `h-*` o `min-h-*` (salvo el patrón de dos líneas de la sección 4);
2. usa un `<select>` crudo;
3. usa un `<input>` crudo que no sea de archivo, casilla, oculto o el control invisible de un campo compuesto;
4. usa un campo `type="date"` o `datetime-local` en vez de `DatePicker`;
5. abre un `Select` con `position="item-aligned"`;
6. pone una lupa con `absolute` sobre un campo en vez de usar `SearchInput`;
7. usa un `<table>` crudo en vez de `Table` (salvo `EligibleListCurrentTable`, que necesita el encabezado fijo);
8. escribe `animate-spin` fuera de `components/ui/` en vez de usar `Spinner`;
9. usa un `<input type="radio">` en vez de `RadioGroup`;
10. usa un `<label>` crudo en vez de `Label`, salvo los 7 que envuelven una tarjeta completa (`RoleOptions`,
    `AssignAssistantModal`, `AdditionalCareersField`, `ExamAmbientesForm`, `SisCodeStep`, `InvitationDetailPanel`,
    `ReportIncidentDialog`);
11. usa un token de texto como fondo (`bg-subtle`, `bg-muted-foreground`).
12. dibuja un icono con `<svg>` en vez de usar Lucide;
13. da a un icono de Lucide un tamaño fuera de la escala de la sección 3.8 (salvo el estado vacío de
    `OpenEntryControlsPage`, pendiente).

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

### 3.7. Inventario de componentes

Antes de escribir HTML crudo o una insignia, aviso o diálogo a mano, se busca aquí. Primitivas en `components/ui/`,
piezas compuestas en `components/common/`.

**Estados y estructura de página**

| Componente | Para qué | Notas |
|---|---|---|
| `PageHeader` | Título, subtítulo, «volver» y acciones principales de una página. | `actions` se apilan en el celular. |
| `LoadingState` | Espera de una consulta. | Esqueleto con `role="status"` y `label` para el lector de pantalla. |
| `EmptyState` | Ausencia de datos como resultado normal. | Icono, título, descripción y una salida (`action`); sin lenguaje de fallo. |
| `ErrorState` | Fallo de una consulta. | Muestra el mensaje del servidor; un 403 se rotula como falta de permiso; `onRetry` opcional. Sin período académico vigente (409, `motivo` `sin_periodo_vigente`) lo rotula así y no ofrece reintentar: la respuesta no cambia hasta que el administrador lo configure. |
| `StatePanel` | Ocupa el lugar de un formulario cuando reintentar no sirve. | Tonos `neutral` (no depende de la persona), `info` (tiene una acción), `success`. |
| `DataPagination` | Paginar una consulta servida por páginas. | Solo cambia el número de página; nunca recorta ni reordena datos. |

**Mensajes e indicadores**

| Componente | Para qué | Notas |
|---|---|---|
| `Badge` | Estado corto en una fila o tarjeta. | Variantes `success`, `warning`, `info`, `neutral`, `brand`, `destructive`, `outline` (y `default`, `secondary`, `ghost`, `link`). Un mapa estado → variante usa el tipo `BadgeVariant`. El estado del examen es `ExamStatusBadge`. |
| `Alert` | Aviso dentro de la página. | Variantes `info`, `warning`, `success`, `destructive`, `neutral` y `default`. Texto a 14 px (`text-sm`); icono opcional a la izquierda. `role="alert"` solo si el aviso aparece por una acción. |
| `Spinner` | Acción en curso dentro de un botón o una fila. | Por defecto es `role="status"` con «Cargando». Si al lado ya hay texto que lo dice (el botón «Guardando…»), es decorativo: `aria-hidden="true"` y `role="presentation"`. Ninguna pantalla escribe `animate-spin`. |

**Diálogos**

| Componente | Para qué | Notas |
|---|---|---|
| `ConfirmDialog` | Confirmar una acción en dos pasos. | Centrado en todos los tamaños (también en el celular). Tocar fuera no lo cierra; Esc y Cancelar sí; el foco empieza en Cancelar. Con `pending`, nada lo cierra y los botones quedan deshabilitados. `tone="danger"` para acciones que sacan a la persona de lo que hacía; `icon`, `children` (resumen, motivo, error) y `contentClassName` (ancho desde `md`). |
| `AlertDialog` | Base de `ConfirmDialog`. | Nunca pasa del alto de la ventana (deja 1 rem arriba y abajo): un texto o resumen largo se desplaza dentro del diálogo. |
| `Dialog` | Formularios y detalles en ventana. | Centrado, `max-w-[calc(100%-2rem)]` en el celular. Para confirmar se usa `ConfirmDialog`, no un `Dialog` armado. |

**Formularios** (además de la sección 3)

| Componente | Para qué | Notas |
|---|---|---|
| `Textarea` | Texto de varias líneas (motivos, observaciones). | Mismo borde, foco y error que `Input`. |
| `RadioGroup` | Elegir una opción entre pocas, visibles. | Nada de `<input type="radio">`. Si la opción es una tarjeta, el `<label>` la envuelve (sección 5). |
| `FormSelect` `emptyOptionLabel` | Quitar una selección ya hecha (grupo en la carga de nómina y en el registro previo). | Agrega esa opción al inicio de la lista; al elegirla, `onValueChange` recibe una cadena vacía. |
| `FormSelect` `listSize="compact"` | Listas cortas en filas densas (la hora del examen). | La lista abierta mide ≈ 200 px (unas 5 opciones) y el resto se desplaza. |
| `FilePicker` | Elegir archivos. | `<input type="file">` oculto y accesible más el disparador que dibuja la pantalla (por *render prop* con `open()`); la validación de tipo y tamaño sigue en cada feature. |
| `Label` | Etiqueta suelta de un control. | Dentro de un formulario va con `FormField` (3.2). |

**Navegación y datos**

| Componente | Para qué | Notas |
|---|---|---|
| `Tabs` `variant="line"` | Pestañas de una página (Incidencias, Invitaciones). | Subrayado con `brand`, 40 px de alto, sin fondo. La variante `default` (cápsula) queda para conmutadores dentro de una tarjeta. |
| `ToggleGroup` | Filtros segmentados (`type="single"`). | Cada opción es un `radio`: flechas para moverse, Espacio o Enter para elegir. El aspecto lo da la pantalla con `data-[state=on]`. |
| `Table` | Toda tabla de datos. | Nada de `<table>` crudo, salvo `EligibleListCurrentTable` (encabezado fijo). |

### 3.8. Iconos

**Librería.** Todos los iconos son de [Lucide](https://lucide.dev) (`lucide-react`, ver `docs/architecture/stack.md`).
No se dibujan iconos con `<svg>` en línea, no se usan otras librerías ni emojis o caracteres (✓, ✕, ▲) como iconos.
Las imágenes de marca (Berto, UMSS, el favicon animado) no son iconos y viven en `src/assets/`.

**Escala.** El tamaño lo pone la primitiva cuando el icono va dentro de un control; en una vista solo se escribe
`size-*` para un icono suelto junto a texto.

| Tamaño | Clase | Dónde | Quién lo fija |
|---|---|---|---|
| 12 px | `size-3` | Insignias (`Badge`) y botones `xs` / `icon-xs`. En una insignia es proporcional a su texto de 12 px. | La primitiva (`Badge` con `!`). |
| 14 px | `size-3.5` | Botones `sm`; junto a texto pequeño (`text-xs`, `sciem-supporting`, `sciem-caption`). | La primitiva o la vista. |
| 16 px | `size-4` | Botones `default` e `icon`, campos, `Alert`, menú lateral y junto a texto normal (`text-sm`). | La primitiva o la vista. |
| 20 px | `size-5` | Botones `lg`, títulos (`sciem-h2`, `sciem-h3`) y encabezados de tarjeta. | La primitiva o la vista. |
| 24 px | `size-6` | Ilustrativo dentro de un círculo de 48 px (`ErrorState`, `PermissionDenied`, resultados de un flujo). | El componente, no la vista. |

Fuera de esta escala no se usan `size-2`, `size-7`, `size-9` ni medidas en píxeles (`size-[18px]`). La única
excepción es el punto del `DropdownMenuRadioItem` (`size-2`), que es un indicador, no un icono.

**Accesibilidad.** Lucide agrega `aria-hidden="true"`: un icono junto a texto es decorativo. Un botón solo con
icono lleva `aria-label`.

### 3.9. Espaciado, alineación y bordes

**Icono y texto en la misma fila.**

- Separación: `gap-1` (4 px) en insignias y texto `xs`; `gap-1.5` (6 px) junto a texto `sm` en una línea de
  datos; `gap-2` (8 px) en avisos, filas y botones (la da la primitiva según su tamaño).
- El icono siempre lleva `shrink-0`: con un texto largo, flexbox lo encogería.
- Si el texto puede ocupar dos líneas, la fila es `items-start` y el icono baja hasta centrarse en la **primera**
  línea: `mt-0.5` para 16 px junto a `text-sm` (línea de 20 px) y `mt-px` para 14 px junto a `text-xs` (línea de
  16 px). Con una sola línea se ve igual que `items-center`, así que es la regla por defecto.
- Dentro de un `Alert`, la primitiva ya baja 2 px los iconos que son hijos directos: no se suma `mt-0.5`, y si la
  vista arma el aviso con `flex`, usa `items-start`, no `items-center`.

**Menú lateral.** Cada fila mide al menos 36 px y centra su contenido; dentro, el icono (16 px) y el contador se
alinean con la primera línea de la etiqueta, y el contador queda a la derecha. En el menú de cada rol ningún icono se
repite, ni entre entradas ni entre una sección y sus entradas, y el icono describe la acción (registrar, editar,
consultar, reporte). La misma acción en dos roles usa el mismo icono. Lo comprueba `navigation.test.ts`.

**Desplazamiento del menú lateral** (escritorio y hoja del celular, `AppSidebar`):

- Solo se desplaza la lista de entradas; la cabecera con el logo y «Cuenta» quedan fijas.
- Barra fina de 6 px (`sciem-scroll-sidebar`): pulgar del color del texto del sidebar al 22 % (40 % al pasar el
  cursor) y canal transparente, en ambos temas (`--sciem-sb-scroll-thumb` y `-hover`). El canal queda reservado
  (`scrollbar-gutter: stable`) para que abrir una sección no corra el texto. En escritorio se ve siempre que haya
  más contenido; en el celular, el sistema la muestra solo al deslizar.
- Degradado de 16 px con el fondo del sidebar, arriba y abajo, solo del lado donde queda contenido oculto. Lo
  deciden dos centinelas con `IntersectionObserver` (sin escuchar el scroll); no recibe clics y no tapa la barra.
- Al cargar y al cambiar de ruta, la entrada activa queda a la vista con `scrollIntoView({ block: 'nearest' })`,
  siempre instantáneo (respeta `prefers-reduced-motion`). Si ya se ve, no se mueve nada.

**Barra de la página.** Ocupa el borde derecho de la ventana a toda la altura; su canal repite la línea inferior de
la barra superior para que esa línea llegue hasta el borde sin un corte.

**Ritmo vertical.**

| Dónde | Valor |
|---|---|
| Página (`AppFrame` › `main`) | `px-4 py-5` en el celular, `px-6 py-6` desde `sm`. |
| Entre bloques de una página (`AppShell`) | `space-y-5` (20 px), con ancho máximo `max-w-7xl`. |
| `PageHeader`: título y subtítulo / acciones | `space-y-1` / `gap-2`; título y acciones se separan `gap-4`. |
| Tarjeta (`Card`) | 16 px de relleno y entre secciones (`--card-spacing`). |
| Diálogo y hoja lateral | `p-4` y `gap-4`; los botones del pie, `gap-2`. |
| Campo (`FormField`): etiqueta, control y ayuda | `gap-1.5` (6 px). |
| Entre campos de un formulario | `space-y-4` (o `gap-4` en rejilla). |

**Radios.** Solo los tokens (`--sciem-radius-*`), nunca un valor escrito (`rounded-[10px]`).

| Clase | Medida | Para qué |
|---|---|---|
| `rounded-xl` | 14 px | Tarjetas, paneles, diálogos y zonas de carga. |
| `rounded-lg` | 10 px | Cajas dentro de una tarjeta, avisos, filas seleccionables y botones. |
| `rounded-md` | 8 px | Campos, botones pequeños, ítems de listas y del menú. |
| `rounded-full` | — | Avatares, círculos de icono, insignias y contadores. |

**Bordes.** 1 px con `border-border` (o `ring-1 ring-border`) en toda tarjeta, panel y diálogo, como manda
`sistema-de-color.md`. 2 px (`border-2`) solo en dos casos: tarjetas seleccionables (el borde cambia a `primary` al
elegir) y zonas para soltar un archivo (`border-dashed`). Un aviso con estado usa el borde de su familia
(`border-warn-border`, etc.).

### 3.10. Panel de sugerencias (control de ingreso)

`SuggestionPanel` y `SuggestionList` (`features/entry-control/components`) muestran los resultados de la búsqueda
por código SIS y por nombre. El panel es un `Popover` anclado al campo, con `portal={false}` para que las opciones
sigan el orden de tabulación.

- Flota sobre el contenido: nunca empuja los campos de abajo ni alarga la página. Tiene el ancho del campo.
- Se ven hasta 4 sugerencias (`VISIBLE_SUGGESTIONS`) y el resto se desplaza dentro. Si la ventana deja menos
  espacio, el panel se achica o se abre hacia arriba. Los avisos (buscando, error, sin coincidencias) siguen los
  mismos límites.
- Nunca elige solo, tampoco cuando queda una única coincidencia.
- Teclado: Tab y las flechas recorren las opciones, que se desplazan a la vista; Enter elige y el foco vuelve al
  campo; Esc cierra hasta que se vuelve a escribir.
- Se cierra al elegir, al borrar el campo y al salir de él.

### 3.11. Pestañas

Cada `TabsTrigger` tiene su `TabsContent`: sin él, `aria-controls` apunta a un elemento que no existe. Solo el panel
activo se dibuja.

### 3.12. Acciones de una tarjeta

- **Tamaño:** la acción principal de una tarjeta usa `default` (48/40 px); si hay una segunda acción, lleva el mismo
  tamaño. `sm` queda para acciones dentro de filas densas (tablas, «Actualizar»).
- **Disposición:** en una fila propia, `flex flex-col gap-2 sm:flex-row`, con los botones `w-full sm:w-auto`: en el
  celular, apilados y a todo el ancho; desde `sm`, en fila con la misma altura. Los botones nunca van sueltos como
  hermanos de los textos de la tarjeta: `space-y-*` les daría margen a unos y no a otros, y quedarían desalineados.
- **Junto a los datos:** si el botón va al lado de los datos de la tarjeta, la fila es `flex flex-col gap-3
  sm:flex-row sm:items-start sm:justify-between` y el bloque de datos `min-w-0 sm:flex-1`. Nada de `flex-wrap`: la
  posición del botón no puede depender del largo del título.
- **Jerarquía:** la principal con la variante `default` y la secundaria con `outline`. La misma acción lleva el mismo
  icono en todas las vistas (seguimiento de ingreso: `ClipboardList`, el del menú).
- **Peligro:** rechazar o reportar desde una tarjeta usa `variant="danger-outline"`; no se arma con `outline` más
  clases de color, porque el fondo de `outline` se mezcla con el tono de la tarjeta.

Lo usan «Mis exámenes», el catálogo de «Seguimiento de ingreso» y el veredicto del control de ingreso.

### 3.13. Hojas laterales (`Sheet`)

- Solo se desplaza el cuerpo. El encabezado y el pie quedan fijos con `shrink-0`; el cuerpo lleva
  `sciem-scroll-thin min-h-0 flex-1`. El `SheetContent` no lleva `overflow-y-auto`: con él se desplaza la hoja
  entera y la barra ocupa también el alto del encabezado.
- En el celular la hoja ocupa todo el ancho (`data-[side=right]:w-full`) y su ancho máximo empieza en `sm`
  (`data-[side=right]:sm:max-w-md`).
- Los valores largos (navegador, UUID) van en `grid-cols-[auto_minmax(0,1fr)]` con `wrap-anywhere`, para que corten
  línea dentro de su columna.

Lo usa el detalle de Bitácora (`AuditLogDetailPanel`).

### 3.14. Etiquetas cortas

Una etiqueta entra en una línea a 360 px. `Label` usa `leading-none`, así que dos líneas quedan pegadas: se acorta el
texto («Código SIS, CI o nombre del estudiante»), no se cambia el interlineado. Lo mismo vale para el texto de ejemplo
del campo: no se corta a 360 px.

## 6. Pendientes

Fase 3 (patrón de vistas), vistos en la revisión visual del 01/12:

- **`IncidentsPage`, «Ordenar por»:** en el celular, la etiqueta va arriba y el selector ocupa todo el ancho. Hoy
  van en la misma fila.
- **Tablas sin versión de celular:** «Mis auxiliares» y «Catálogo de materias» cortan columnas a 390 px.

Pruebas que superan el límite de 5 s cuando corre la suite completa (pasan al correrlas solas; revisar al cierre de
RNF-19 si conviene subirles el tiempo o aligerarlas):

- `src/features/incidents/pages/ReportIncidentPage.test.tsx` › «Reportar incidencia desde el menú (HU-042)» ›
  «envía el reporte, muestra el aviso y cuenta «2 incidencias» sin tocar las rutas de beneficios».
- `src/features/exams/components/ExamForm.test.tsx` › «ExamForm - hora» › «permite elegir hora y minutos en formato
  AM/PM».
- `src/features/exams/pages/ExamControlPage.finish.test.tsx` › «HU-047 · Terminar examen» › «permite cancelar una
  ampliación y muestra el 422 de ambiente al volver a intentar».
- `src/features/reports/security/pages/AuditLogReportPage.exports.test.tsx` › «AuditLogReportPage — pruebas
  complementarias» › «exporta excel sin limitar los registros a la pagina actual».
- `src/app/router/AppRouter.passwordChange.test.tsx` › «pantalla «Cambiar contraseña»» › «tras cambiarla, el
  login con la contraseña nueva entra directo, sin volver a pedir el cambio».

**B. Iconos y alineación**

- Círculos de icono repetidos en los diálogos: cada uno arma su `span` redondo con tamaño y tono propios en vez de
  compartir uno (como el de `ConfirmDialog`).
- `GroupOwnerCell` usa `text-[10px]`, fuera de la escala tipográfica.
- Los chips de grupos de `MyAssistantsPage` no siguen a `Badge`.
- Encabezados de sección del menú: el icono va en un cuadro de 24 px con 14 px de icono y las entradas a 16 px sin
  cuadro, en otra columna (sangría `ml-5 pl-2`). Unificarlos cambia el aspecto del menú.

**Fase 3**

- `IconBadge`: un componente para el círculo de icono con tonos, en los 8 diálogos y paneles que lo repiten.
- `OpenEntryControlsPage` arma a mano su carga (`<p>`) y su estado vacío (icono de 36 px) en vez de `LoadingState`
  y `EmptyState`.
- Control de ingreso: el enlace «← Control de ingreso» queda cortado bajo la barra superior.
- Control del examen: el horario original se muestra como «23:24–2/12/26, 00:54»; es uno de los formatos de fecha sin unificar.
- Insignias con borde de color (`variant="outline"` más `border-*`) en `RectifyRecordList`,
  `RectificationRequestItem`, `ExceptionalMark` y `EligibleListUploadFlow`: no hay una variante con borde.

**C. Estructura**

- Tablas que se cortan en el celular: Mis auxiliares, Catálogo de materias, Programados, Reportes, Invitaciones
  enviadas y Asignaciones.
- «Ordenar por» de Incidencias en el celular (ver arriba).
- Filas seleccionables duplicadas: `IncidentItem`, `InvitationsList`, `RectifyStudentMatches`, `SuggestionList`
  y `AssignGroupsForm` resuelven cada una la fila clicable, su foco y su estado elegido.
- Ciclos de imports: `components/layout` → features, y `exams` ↔ `groups`.
- Avisos sin pasar a `Alert`: las 2 franjas de `LateEntryRequestList` y los 3 avisos sin rol de
  `VerificationResult`; el aviso de capacidad de `AcceptInvitationDialog` sigue hecho a mano.
- La zona de habilitados dice «Arrastre», pero no tiene arrastrar y soltar.
- Funciones `formatDate` e iniciales que no se unificaron con `lib/format` (ver el reporte del lote 4).

## 7. Historial de cambios

| Versión | Fecha | Requerimiento | Cambio |
|---|---|---|---|
| 1.0.0 | 2026-11-30 | RNF-19 | Escala de controles 48/40 · 40/32 · 32/24 · 48 en las primitivas, `Select` abre debajo del campo con su mismo ancho, `DatePicker` con calendario propio, se agregan `NumberInput` y `Checkbox`, se quitan las alturas escritas a mano en las pantallas y se agrega `designSizes.test.ts`. |
| 1.1.0 | 2026-12-01 | RNF-19 | `NumberInput`: stepper fino (▲ ▼) en escritorio con repetición al mantener presionado, y número y sufijo juntos en el celular. Se agrega `SearchInput` y lo usan los 13 buscadores; filas de filtros de Bitácora y su reporte alineadas y sin recortes; guardián de lupas. |
| 1.2.0 | 2026-12-01 | RNF-19 | Inventario de componentes (3.7): estados de página, `Badge` y `Alert` con sus variantes, `Spinner` decorativo, `ConfirmDialog` (centrado también en el celular), `Dialog`, `Textarea`, `RadioGroup`, `FilePicker`, `Tabs` `line`, `ToggleGroup`, `Table` y `FormSelect` `compact`. Guardianes nuevos: `<table>`, `animate-spin`, radio y `<label>` crudos, y tokens de texto como fondo. Pendientes B y C. |
| 1.3.0 | 2026-12-01 | RNF-19 | Iconos (3.8): solo Lucide, escala 12/14/16/20 y 24 ilustrativo, con guardianes de `<svg>` y de escala; el menú no repite iconos dentro de cada rol. Espaciado, alineación y bordes (3.9): icono en la primera línea, ritmo vertical, radios y bordes. `ErrorState` sin período vigente. Pendientes nuevos. |
| 1.3.1 | 2026-12-02 | RNF-19 | Desplazamiento del menú lateral (3.9): barra fina con los colores del sidebar, degradados de «hay más» y entrada activa a la vista al cambiar de ruta. La línea de la barra superior llega hasta el borde junto a la barra de la página. |
| 1.3.2 | 2026-12-02 | RNF-19 | Panel de sugerencias del control de ingreso (3.10): flotante, 4 filas visibles, dentro de la ventana y con flechas. `DatePicker` `resetKey`, `FormSelect` `emptyOptionLabel`, `AlertDialog` con desplazamiento, pestañas con su panel (3.11) y objetivos táctiles de los botones de cerrar avisos. |
| 1.3.3 | 2026-12-11 | RNF-19 | Celular: sin `flex-1` en controles que pasan a columna (4); acciones de tarjeta en `default`, apiladas en el celular y en fila desde `sm`, `danger-outline` para rechazar (3.12); hojas con encabezado y pie fijos y barra fina en el cuerpo (3.13); etiquetas y textos de ejemplo en una línea a 360 px (3.14). Se corrigen Mis exámenes, Seguimiento de ingreso, Rectificar registro, el veredicto del control de ingreso y el detalle de Bitácora. |
