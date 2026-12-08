# Convención de commits de SCIEM

Use Conventional Commits para que el equipo pueda revisar, rastrear y revertir unidades lógicas de trabajo.

## Estructura

```text
<tipo>[<alcance opcional>]: <descripción>

[<cuerpo opcional>]
```

Si incluye el alcance, escríbalo entre paréntesis e identifique el módulo o la parte del sistema, por ejemplo `feat(auth): agrega validación de token expirado` o `fix(api): corrige timeout en endpoint de usuarios`.

## Tipos

| Tipo | Uso |
| --- | --- |
| `feat` | Nueva funcionalidad. |
| `fix` | Corrección de un error o problema. |
| `refactor` | Modificación o reorganización de código que conserva el comportamiento. |
| `docs` | Cambios exclusivamente documentales. |
| `style` | Formato, estilo o estructura que conserva la lógica. |
| `test` | Pruebas nuevas o modificadas. |
| `perf` | Mejoras de rendimiento. |
| `build` | Cambios en el sistema de compilación o dependencias externas. |
| `ci` | Archivos o scripts de integración continua. |
| `chore` | Mantenimiento o configuración del proyecto. |

## Título, cuerpo y trazabilidad

- Escriba en imperativo español, por ejemplo `agrega`, `corrige` o `elimina`. Describa qué hace el cambio. Termine sin punto final y use minúsculas salvo en siglas y nombres propios.
- Para el título completo, el estándar general recomienda hasta 50 caracteres y fija 72 como límite absoluto.
- Si el mensaje lleva cuerpo, sepárelo del título con una línea en blanco. Explique el motivo, use viñetas para cambios relacionados cuando aporten claridad y procure un máximo de 72 caracteres por línea.
- Mantenga fuera de los commits los archivos generados, los secretos y las credenciales. Respete el versionado de lockfiles según la [guía de desarrollo](development-guidelines.md#entorno-y-dependencias).

Para un Pull Request, la [plantilla](../../.github/pull_request_template.md) exige hasta 50 caracteres en los títulos del PR y de sus commits. Si hay una HU o un RNF acreditado que corresponda al cambio, añada `Refs: HU-XXX` o `Refs: RNF-XX` en el cuerpo del commit con el identificador aplicable. Quien integra por squash conserva el formato Conventional Commits en el título.

```text
feat: agrega registro de usuarios
fix: corrige error al iniciar sesión
refactor: separa lógica de autenticación
```

## Cambios pequeños y específicos

Divida el trabajo en commits que representen unidades lógicas comparables con estas cuatro etapas:

```text
feat: crea modelo de usuario
feat: agrega servicio de usuarios
feat: agrega formulario de registro
test: agrega pruebas de registro de usuarios
```

### Ejemplos históricos de la fuente

La siguiente transcripción conserva los ejemplos en infinitivo para documentar su procedencia. Al redactar mensajes, aplique las formas imperativas de las secciones anteriores.

```text
feat: agregar inicio de sesión
fix: corregir validación del correo electrónico
refactor: reorganizar servicio de usuarios
docs: actualizar documentación de instalación
style: ajustar formato del código
test: agregar pruebas para autenticación
chore: actualizar dependencias

feat: hacer todo el módulo de usuarios

feat: crear modelo de usuario
feat: agregar servicio de usuarios
feat: agregar formulario de registro
test: agregar pruebas para registro de usuarios
```

La fuente usa `feat: hacer todo el módulo de usuarios` como ejemplo de un cambio que debe dividirse.

## Fuentes

- `.claude/rules/git-commits.md` aporta la estructura, los tipos, la regla de imperativo, los límites y los ejemplos. En la consolidación se distinguieron los ejemplos originales en infinitivo y las formas que cumplen el estándar.
- El [README principal](../../README.md#convenciones-y-flujo-de-trabajo) recoge el uso de referencias HU/RNF verificadas para dar contexto al cambio.
- La [plantilla de PR](../../.github/pull_request_template.md) y la decisión del equipo fijan los requisitos específicos de título y referencias para la revisión.
