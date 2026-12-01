# Logo de SCIEM — Berto

> **Un solo ojo, y no se le escapa nada.**

![Tablero de presentación](kit/tablero-berto.png)

Berto es el vigilante de la puerta: identifica a cada estudiante, revisa y confirma que puede ingresar. Su único
ojo es un lente de cámara que parpadea con dos párpados, como un obturador, y los audífonos son los de un auxiliar
en el punto de control.

Es la identidad del **producto SCIEM**, no de Corvus Code S.R.L. ni de la UMSS. Para verlo en uso, levanta el
frontend (`npm run dev`): está en la pestaña, el login y el menú lateral.

## Qué archivo usar

| Necesito | Archivo (dentro de `kit/`) |
|---|---|
| Logo sobre fondo claro | `logotipo/sciem-horizontal-color-claro.svg` o `sciem-vertical-color-claro.svg` |
| Logo sobre fondo oscuro | `logotipo/sciem-horizontal-color-oscuro.svg` o `sciem-vertical-color-oscuro.svg` |
| Impresión a un color | `logotipo/sciem-*-negro.svg` o `sciem-*-teal.svg` |
| Logo sobre un color sólido | `logotipo/sciem-*-blanco.svg` |
| Solo Berto, 48 px o más | `simbolo/berto-color-claro.svg` y `-oscuro.svg` |
| Solo Berto, de 16 a 47 px | `simbolo/berto-pequeno-claro.svg` y `-oscuro.svg` |
| Solo Berto, un color | `simbolo/berto-plano-negro.svg`, `-teal.svg` o `-blanco.svg` |
| Estados | `estados/` (esperando, verificando y autorizado) |
| Ilustraciones | `cuerpo/` (saludo y autorizado; no es el logo) |
| Animaciones para la aplicación | `animado/` (SVG que miran y parpadean: detallado, pequeño y cuerpo entero saludando) |
| Animaciones para documentos o redes | `gif/` (símbolo, logo con «SCIEM» y cuerpo, en claro y oscuro) |
| Documentos y diapositivas | `png/` (fondo transparente) |
| Pestaña, web y celular | `web/` |

«claro» y «oscuro» indican **el fondo donde se coloca**. Los SVG son los originales. Los PNG son copias.

Los GIF tienen **fondo sólido** (`#F3F8F8` en claro y `#05383E` en oscuro). Úsalos solo sobre ese color. En la
aplicación conviene usar SVG: en modo oscuro el sidebar es `#0C100F` y el GIF se vería como un recuadro.

## Color

| Nombre | HEX | RGB | CMYK aproximado | Uso |
|---|---|---|---|---|
| Teal SCIEM | `#005E68` | 0, 94, 104 | 100/10/0/59 | Marca, «SCIEM» sobre claro, borde de pestaña en claro. Es `--sciem-brand` |
| Contorno | `#05383E` | 5, 56, 62 | 92/10/0/76 | Contorno de Berto sobre claro |
| Lente | `#032A2F` | 3, 42, 47 | 94/11/0/82 | Fondo del lente y pupila |
| Teal medio | `#2E7F82` | 46, 127, 130 | 65/2/0/49 | Párpado inferior y favicon en mapa de bits |
| Teal claro | `#6BB8B9` | 107, 184, 185 | 42/1/0/27 | Contorno sobre fondo oscuro |
| Ojo | `#8FF3EA` | 143, 243, 234 | 41/0/4/5 | Iris y luz de antena. No es un token de la aplicación |
| Carcasa | `#F6FBFB` | 246, 251, 251 | 2/0/0/2 | Cabeza y cuerpo |
| Sombra de carcasa | `#C9E2E3` | 201, 226, 227 | 11/0/0/11 | Media luna que da volumen |
| Detalle claro | `#E8F6F5` | 232, 246, 245 | 6/0/0/4 | Puntos del lente |

El CMYK es una conversión matemática: requiere prueba de imprenta. No se definieron colores Pantone. El ámbar
sigue reservado para advertencias y no forma parte de la marca.

## Tipografía

«SCIEM» va siempre en mayúsculas, con contornos de **Poppins 700** (licencia OFL). En los SVG las letras ya son
trazos y no requieren tener la fuente instalada.

## Reglas de uso

- **Espacio libre:** deja alrededor del logo al menos un cuarto de la altura de la cabeza de Berto.
- **Tamaño mínimo en pantalla:** logo horizontal a color, 48 px de alto; por debajo, usa la versión pequeña junto
  al texto «SCIEM». Versión plana, 24 px.
- **Tamaño mínimo impreso (sugerido, sin probar en papel):** cabeza de Berto de 10 mm.
- **No hagas esto:** estirar o girar el logo, cambiar sus colores, volver a poner la banda de la frente, meter el
  icono de pestaña en un cuadrado, añadir sombras o poner la versión «claro» sobre un fondo oscuro.
- **Excepción:** los iconos de celular (`apple-touch-icon.png`, `icon-*.png`) llevan fondo claro porque el sistema
  operativo exige un fondo opaco.
- **Estados:** nunca comuniques un resultado solo con Berto; acompáñalo del texto («AUTORIZADO»). El kit no
  incluye un estado «No habilitado».

## Pestaña del navegador

| Archivo en `kit/web/` | Para qué |
|---|---|
| `favicon.svg` | Icono fijo; su borde cambia con el tema claro u oscuro |
| `favicon.ico`, `favicon-16/32/48.png` | Respaldo; usan un teal medio que sirve en ambos temas |
| `apple-touch-icon.png`, `icon-192.png`, `icon-512.png`, `icon-maskable-512.png` | Pantalla de inicio del celular |
| `site.webmanifest` | Declaración de los iconos de celular |
| `pestana/` | Cuadros del parpadeo y la mirada en la pestaña |

La animación está en `frontend/src/lib/tabIcon.ts` y la inicia `main.tsx`. Cambia el icono por código, porque
Chrome y Edge no animan un GIF como icono. Los cuadros van incrustados en la compilación, así que **no genera
peticiones al servidor**. No se anima si el sistema pide reducir movimiento. Con la pestaña en segundo plano el
navegador puede frenar los temporizadores.

## Dónde está en la aplicación

| Lugar | Código (dentro de `frontend/`) | Archivo usado |
|---|---|---|
| Pestaña y celular | `index.html`, `public/`, `src/lib/tabIcon.ts` | Iconos de `web/` y cuadros de `web/pestana/` |
| Login, panel de marca | `src/features/auth/components/BertoWatcher.tsx` | Capas de `animado/capas/` a 60 px; el ojo sigue al mouse |
| Menú lateral, cabecera | `src/components/layout/AppSidebar.tsx` | `berto-pequeno-oscuro-animado.svg` a 30 px |
| Login, bajo el título | `src/features/auth/components/BertoGreeting.tsx` | `berto-cuerpo-saludo-oscuro-animado.svg`, 192 px de alto (240 px desde 1280 px de ancho); habla al acercar el mouse |
| Login en el celular, sobre «Ingresar» | `src/features/auth/components/BertoWavingPicture.tsx` | `berto-cuerpo-saludo-claro-animado.svg` u `-oscuro-`, según el tema, a 144 px |

Berto de cuerpo entero aparece en el panel desde 768 px de ancho y 680 px de alto. En el celular saluda en el hueco
que queda sobre el botón «Ingresar», desde 700 px de alto y con el teclado cerrado.

**Con mouse** (no en pantallas táctiles):

- El ojo de la cabeza junto a «SCIEM» sigue al puntero, también hacia abajo. Para eso la cabeza va en tres capas
  (`animado/capas/`: cabeza, ojo y párpados). Sin mover el mouse 2,5 s, vuelve a mirar por su cuenta.
- Al acercarse a Berto de cuerpo entero, dice una frase en un globo («¡No hagas trampa!», «Te estoy viendo.»…).

En el celular no sigue el dedo: mira a los lados por su cuenta. Con «reducir movimiento» queda quieto.

El globo lleva el logo de la UMSS (`frontend/src/assets/logos/umss-teal.png`) solo en teal: el rojo del original no
combina con la paleta. Las líneas van en el teal del sidebar (`#05383E`), engrosadas para que se lean a 32 px, y las
alas en el teal de marca oscuro (`#2E7F82`). Es de la universidad, no de SCIEM: va aparte del dibujo de Berto y no
se redibuja.

Los SVG de `animado/` se mueven con CSS propio, sin JavaScript. El detallado flota, mira, parpadea y gira el anillo
del ojo. El pequeño solo mira y parpadea, porque a 28 px la flotación se vería como un temblor. Ambos se quedan
quietos si el sistema pide reducir movimiento.

- El login y el menú usan la versión «oscuro» porque sus paneles son oscuros en los dos temas.
- El mismo marco del login cubre «Cambiar contraseña». El menú lateral cubre escritorio y celular.
- Los archivos de `frontend/public/` y `frontend/src/assets/logos/` son **copias** del kit. Si cambia el logo,
  se actualizan los dos lugares.
- No se recomienda ponerlo en cabeceras de pantalla, tablas ni en el veredicto de «Control de ingreso»:
  competiría con el resultado y falta el estado «No habilitado».

## Compatibilidad con el stack

Según [`docs/architecture/stack.md`](../../architecture/stack.md):

- El código está en TypeScript y React, sin dependencias nuevas, y compila con las versiones fijadas.
- El kit contiene solo imágenes (SVG, PNG, GIF, ICO) y el manifiesto web; no tiene código ni páginas HTML.
- La compilación se probó sirviendo los iconos y la portada con Apache 2.4.62. No se probó en el servidor del
  laboratorio.
- Las rutas de los iconos (`/favicon.svg`, `/icon-192.png`…) suponen que la aplicación se publica en la **raíz**
  del dominio. En una subcarpeta hay que ajustar `site.webmanifest` y definir `base` en Vite.

## Pendiente antes de oficializar

- Búsqueda de marcas (incluido el nombre «Berto») y búsqueda inversa de imagen. Un robot claro de un solo ojo es
  una idea frecuente.
- Revisar la pestaña animada en Firefox y Safari.
- Prueba de impresión. La versión plana puede leerse como cámara o diana.
- A 16 px la antena y los detalles finos se suavizan: se reconocen la silueta y el ojo.
- Los SVG usan trazos y, en algunos cuadros, recortes; antes de enviar a imprenta o corte, expandirlos.
