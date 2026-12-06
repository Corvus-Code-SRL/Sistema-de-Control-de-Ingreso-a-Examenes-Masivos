# Manual de Usuario de SCIEM

Manual de usuario del Sistema de Control de Ingreso a Exámenes Masivos, en LaTeX. Corvus Code S.R.L. para la
Universidad Mayor de San Simón. Versión 1.0, borrador.

## Compilar

Requisitos: TeX Live con `lualatex`, `latexmk` y `texlive-luatex` (en Ubuntu/WSL:
`sudo apt install texlive-luatex`). La tipografía es Latin Modern, la nativa de LaTeX.

```bash
cd docs/manual-usuario
latexmk                              # build/main.pdf
latexmk prueba-diseno.tex            # página de prueba del diseño
herramientas/revisar-huecos.sh       # figuras que faltan, datos pendientes y huecos de paginación
```

Con VS Code: extensión LaTeX Workshop; `main.tex` declara `% !TeX program = lualatex` y la extensión usa
`.latexmkrc`.

## Estructura

| Carpeta | Contenido |
|---|---|
| `main.tex` | Documento principal: preliminares, capítulos 1 a 10 y apéndices A a E |
| `preliminares/` | Portada (estándar de documentación v2.0) e historial de versiones |
| `capitulos/`, `apendices/` | Un archivo por capítulo |
| `estilo/sciem-manual.sty` | Fuentes, colores de los tokens de diseño, títulos, cajas y macros de figuras |
| `figuras/<rol>/` | Capturas: `<seccion>-<nn>.png` |
| `logos/` | SCIEM (del kit de `docs/branding/logo`) y Corvus Code (provisional) |
| `auditoria/` | Auditoría del código que respalda el manual: roles, pantallas, módulos, discrepancias, datos demo |
| `herramientas/` | `revisar-huecos.sh`; `capturar.sh` y `capturas/` (guiones de Playwright, uno por rol) |

Las capturas son reales: Playwright sobre SCIEM en marcha con los datos demo de `php artisan sciem:poblar-demo`,
en modo claro (`herramientas/capturar.sh <rol>`). La receta completa (respaldo,
poblado, planificador, ventanas de tiempo y capturas) está en `.claude/skills/sciem-manual/SKILL.md`.

`logos/corvus-code.png` es provisional (483 × 512, fondo blanco): reemplazarlo por la versión oficial del
logo cuando esté disponible, con el mismo nombre.
