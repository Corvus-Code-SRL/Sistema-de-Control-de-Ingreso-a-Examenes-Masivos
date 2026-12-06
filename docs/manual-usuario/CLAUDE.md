# Manual de Usuario de SCIEM (LaTeX)

Manual para Administrador, Docente, Auxiliar y Docente invitado, de 200 a 300 páginas, en español
(registro «usted»), sin emojis. Lo escribe Corvus Code S.R.L. para la UMSS. Antes de poblar datos, capturar o
compilar, cargar la skill `sciem-manual` (`.claude/skills/sciem-manual/SKILL.md`).

## Reglas

- **Etiquetas copiadas del código**: botones, campos, menús, estados y mensajes se copian de `frontend/src`,
  nunca de memoria ni de las notas del equipo. Si el código y una nota difieren, gana el código y la diferencia
  va a `auditoria/discrepancias.md`.
- **Solo lo que existe**: las funciones que no existen en `develop` no se documentan (ver
  `auditoria/discrepancias.md`).
- **Ningún archivo pasa de 600 líneas**. Un `.tex` por capítulo en `capitulos/`; si un capítulo crece,
  dividirlo en `capitulos/<nn>-<nombre>/<seccion>.tex` y unirlos con `\input`.
- **Figuras**: `figuras/<rol>/<seccion>-<nn>.png` (`rol`: comun, administrador, docente, auxiliar,
  invitado). Escritorio con `\pantalla`, celular con `\movil` o `\moviles`. Si la captura falta, el macro deja
  un recuadro del tamaño final: no hace falta comentar la figura.
- **Solo capturas reales** de SCIEM en marcha con los datos demo (`sciem:poblar-demo`), tomadas con Playwright por
  `herramientas/capturar.sh <rol>` (guiones en `herramientas/capturas/`, uno por rol), en modo claro, a 2x:
  escritorio 1280 × 800 y celular 390 × 844. El recorte al contenido útil lo hace el guion. Nunca imágenes
  generadas, dibujadas ni maquetas. Nunca datos reales de personas. Todas las capturas de escritorio van a la
  misma escala y nunca se reducen para que entren: si una es alta, se recorta en el guion (`max`).
- **Ubicación**: las tablas van en `[H]`, justo después de su párrafo. Las capturas (`\pantalla`, `\movil`,
  `\moviles`) van en `[!ht]`: si no entran, el texto siguiente llena la página y la captura abre la siguiente,
  sin salir de su sección (`placeins`). `\pantalla[H]{…}` la fija donde está. Ninguna corta una frase. Una
  tabla que puede pasar de página va en `xltabular` con el encabezado repetido.
- **Colores solo por los nombres de `estilo/sciem-manual.sty`** (`sciemBrand`, `sciemWarnSoft`…), que
  salen de los tokens de `frontend/src/index.css`. Nada de colores nuevos.
- Dato que falta confirmar: `\pendiente{qué falta}`. Nunca inventar contactos, correos ni teléfonos.

## Macros

| Macro | Uso |
|---|---|
| `\boton{Guardar}` | Botón |
| `\campo{Correo}` | Campo, columna o pestaña |
| `\ruta{Exámenes\menu Mis exámenes}` | Camino en el menú |
| `\estado{En curso}` | Estado que muestra la pantalla |
| `\archivo{plantilla.csv}` | Nombre de archivo |
| `procedimiento{Título}`, `nota`, `consejo`, `aviso`, `peligro` | Cajas; `\resultado{…}` cierra un procedimiento |
| `procedimiento[breakable]{Título}` | Solo con más de 7 pasos: los cortos no se parten entre páginas |

## Compilar

`latexmk` (lualatex, salida en `build/`) o LaTeX Workshop. Revisar figuras, pendientes y huecos con
`herramientas/revisar-huecos.sh`. `prueba-diseno.tex` muestra todos los elementos en pocas páginas.
Tipografía: Latin Modern, la nativa de LaTeX (`lmodern`); no hay fuentes propias.
