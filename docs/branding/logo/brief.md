# Brief de diseño — logotipo de SCIEM

Estado: logo aprobado, Berto (2026-11-28) · Alcance: identidad del **producto SCIEM**, no de Corvus Code S.R.L. ni de la UMSS.

## Resumen

SCIEM es la plataforma web que controla el ingreso a exámenes masivos de la Universidad Mayor de San Simón
(Facultad de Ciencias y Tecnología): identifica y valida a cada estudiante en el punto de control, registra
tardanzas, intentos no autorizados e incidencias con evidencia, y mantiene centrales de riesgo. La desarrolla
Corvus Code S.R.L. en el marco de la materia TIS (convocatoria CPTIS-452026-2026).

## Audiencia

- **Usuarios directos:** Administrador, Docente y Auxiliar. El Auxiliar opera el punto de control con mucha
  gente y poco tiempo.
- **Público indirecto:** los estudiantes que pasan por el control. No usan el sistema, pero lo ven en
  pantallas y documentos.
- **Dónde se ve la marca:** cabecera del sidebar (24 px sobre fondo oscuro), pantalla de ingreso (48 px),
  pestaña del navegador (favicon de 16 px), temas claro y oscuro, documentos impresos en un color.

## Personalidad

- **Adjetivos:** confiable, ágil, ordenado, preciso, institucional.
- **Evitar que se sienta:** policial o amenazante, infantil, genérico.
- **Idea central:** cada persona de una multitud pasa por un ingreso ordenado y verificado.

## Panorama y clichés a evitar

Escudos, candados, birretes, libros, lápices, checks genéricos, huellas digitales y el azul tecnológico de
siempre. En la biblioteca de referencia, los escudos dominan la categoría de seguridad. Además, como el logo
vive dentro de una interfaz, debe evitar parecerse a iconos de UI comunes (menú, información, arrastrar,
cerrar sesión).

## Historial de exploración

| Ronda | Qué se exploró | Resultado |
|---|---|---|
| 1 y 2 | Símbolos sobre el nombre y sobre el control de ingreso | Descartadas |
| 3 | Conceptos con historia: cuervo, vicuña y símbolo abstracto | Se pidió más carácter |
| 4 y 5 | Mascotas animadas y robots | Berto fue el favorito |
| 6 | Boberto y Vigía | Boberto no gustó |
| 7 | Berto sin la banda de la frente y con pestaña nueva | **Aprobada** |

Los archivos de las pruebas se eliminaron al cerrar el kit. La guía vigente es [README.md](README.md).

## Restricciones

- **Color:** el teal institucional existente, `--sciem-brand` `#005E68` (oscuro `#2E7F82`). Sidebar
  `#05383E`. El ámbar `#FFCB32` está reservado para advertencias (`docs/design/sistema-de-color.md` §3.2),
  así que no es color de marca.
- **Tipografía:** Poppins 700 (`--font-brand`) como referencia del wordmark. Las letras van como
  contornos, sin depender de fuentes instaladas.
- Sin usar el escudo ni elementos de la identidad de la UMSS.

## Criterios de éxito

- Se reconoce a **24 px sobre el sidebar `#05383E`** y como **favicon de 16 px**.
- Funciona en un color, invertido y en escala de grises.
- Es distinto de las referencias del shelf test y de los iconos de interfaz.
- Su idea se explica en una frase.

## Entregables

1. Hoja de conceptos (3 direcciones) → elección.
2. Kit de la dirección elegida (solo tras aprobación): paleta, versiones en un color e invertida, lockups,
   corte para tamaño pequeño, favicon y set de iconos web, tablero de presentación y guía breve de uso.

La integración en `frontend/` es un paso posterior y separado.

## Supuestos

1. El logo es del producto SCIEM, no de Corvus Code ni de la UMSS.
2. Se mantiene el teal existente; no se propone paleta nueva.
3. El wordmark usa contornos de Poppins 700 (licencia OFL).
4. A falta de competidores concretos, el shelf test usa marcas de las categorías educación y seguridad e
   identidad de la biblioteca de la skill `logo-design`, solo como referencia.

## Archivos

| Ruta | Contenido |
|---|---|
| `README.md` | Guía del logo e integración prevista |
| `brief.md` | Brief e historial |
| `kit/` | Archivos finales de Berto |
