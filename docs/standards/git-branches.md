# Convención de ramas de SCIEM

GitFlow define el recorrido de las ramas entre `develop`, que integra el trabajo ordinario, y `main`, que conserva la línea estable. Consulte esta guía antes de crear, nombrar o integrar una rama.

## Tipos, nombres y destinos

El patrón general es `<tipo>/<identificador>-<descripcion-corta>`. `refactor/` lleva solo descripción y `release/` lleva solo la versión. Use la tabla para elegir el identificador, el origen y el destino.

| Tipo | Uso | Identificador | Origen | Destino |
| --- | --- | --- | --- | --- |
| `feature/` | Historia de Usuario con valor para el usuario o cliente | `HU-<id>` obligatorio | `develop` | `develop` |
| `tech/` | Requerimiento no funcional con ID propio, como seguridad, rendimiento, despliegue o respaldos | `RNF-<id>` obligatorio | `develop` | `develop` |
| `fix/` | Error detectado antes de producción | `HU-<id>` o `RNF-<id>` del ítem que se corrige, obligatorio | `develop` | `develop` |
| `refactor/` | Reorganización sin cambios de comportamiento y sin HU o RNF asociado | Descripción corta sin identificador | `develop` | `develop` |
| `release/` | Preparación y estabilización de una versión | Versión SemVer `vX.Y.Z` | `develop` | `main` y `develop` |
| `hotfix/` | Corrección urgente de un error crítico en producción | Versión `vX.Y.Z` y descripción corta | `main` | `main` y `develop` |

Una tarea técnica que forma parte de una Historia de Usuario se desarrolla en la rama de esa HU. Por ejemplo, la red de control en tiempo real de HU-10 se trabaja en su `feature/`. Reserve `tech/` para los RNF con ID propio. Un RNF puede agregar o cambiar comportamiento, como al incorporar autenticación.

Use una `refactor/` para reorganizaciones amplias, como cambiar la organización de carpetas, el patrón de diseño o la comunicación entre módulos, siempre que se conserve el comportamiento y el contrato API. Los refactors pequeños, como limpiar un servicio o extraer una función, pueden quedar como commits `refactor:` dentro de la `feature/`, `tech/` o `fix/` en curso. Para un `refactor/` o `tech/` transversal, avise al equipo y mantenga la rama abierta el menor tiempo posible para limitar conflictos.

## Trazabilidad y numeración

- Las Historias de Usuario y los requerimientos no funcionales tienen secuencias correlativas independientes (`HU-…` y `RNF-…`). Consulte el último identificador vigente en el Product Backlog. El ID se conserva si el ítem cambia de sprint o de alcance.
- Antes de crear una `feature/`, `tech/` o `fix/`, debe existir la tarjeta de Trello correspondiente con su ID asignado. Consulte la descripción de la tarjeta o del Product Backlog para conocer el significado del ID.
- Las ramas nuevas usan el formato de dos dígitos de la secuencia correspondiente. Hasta el Product Backlog v4 se usaban identificadores de tres dígitos (`HU-001` a `HU-056`), incluidos los requerimientos no funcionales. Conserve los nombres de ramas, commits y PR históricos. Por ejemplo, `HU-012` del backlog original era «Registrar ambiente», hoy `HU-07`, y `HU-12` del backlog actual es «Iniciar examen». La descripción ayuda a desambiguar el historial.

## Escritura del nombre

1. Use minúsculas, salvo las mayúsculas del identificador, como `HU-11` y `RNF-02`.
2. Evite tildes, `ñ`, espacios y caracteres especiales. Use `/` solo para separar el tipo del resto del nombre y guiones (`-`) para separar las palabras de la descripción.
3. Use una descripción breve de un máximo de cuatro o cinco palabras que indique qué hace la rama.
4. Se prohíben el guion bajo (`_`), el `camelCase` y los nombres personales genéricos como `juan-cambios`, `prueba` o `dev-ana`. Use uno de los seis tipos definidos.

```text
feature/HU-07-registrar-ambiente
feature/HU-08-habilitar-auxiliar
feature/HU-11-verificar-informacion-estudiante
tech/RNF-02-autenticacion
tech/RNF-03-proteccion-rutas-por-rol
tech/RNF-10-disponibilidad-ingreso
fix/HU-05-modelo-nomina
fix/RNF-02-manejo-401-frontend
refactor/reorganizar-modulo-autenticacion
refactor/migrar-arquitectura-servicios
release/v1.3.0
hotfix/v1.2.1-login-docente
```

## Integración y conservación

Integre `feature/`, `tech/`, `fix/` y `refactor/` a `develop` mediante Pull Request. Integre `release/` y `hotfix/` tanto a `main` como a `develop`. Las correcciones urgentes de producción requieren integrar el `hotfix/` en ambas ramas de inmediato.

Durante la entrega final, conserve **todas las ramas locales y remotas**, incluidas las ya fusionadas o integradas. Preserve expresamente las ramas RNF por trazabilidad. Después de la entrega, eliminar una rama es opcional y requiere autorización del equipo.

## Fuentes y decisiones

- `.claude/skills/git-branches/SKILL.md` y `.agents/skills/git-branches/SKILL.md` aportan los tipos, nombres, ejemplos, numeración histórica y flujo GitFlow.
- `AGENTS.md` y `CLAUDE.md` recogen `develop` como origen ordinario. La consolidación confirma el origen `main` para `hotfix/` y remite los correlativos vigentes al Product Backlog, pues una de las fuentes indicaba rangos fijos.
- El [README principal](../../README.md#convenciones-y-flujo-de-trabajo) recoge la conservación de ramas RNF. La decisión de cierre extiende la conservación a todas las ramas locales y remotas durante la entrega y sustituye la eliminación automática posterior a la fusión.
