# SCIEM — Sistema de Control de Ingreso a Exámenes Masivos

Plataforma de Corvus Code S.R.L. para la Universidad Mayor de San Simón: control de ingreso, validación e incidentes en exámenes masivos.

**IMPORTANTE**: responde siempre en español, sin importar el idioma de la consulta. Esto aplica solo a tus respuestas y explicaciones — el código sigue las reglas de idioma de `.claude/rules/code-style-backend.md`.

Monorepo: `deployment/` (Docker) no es necesario para dev local.

## Comandos

**Backend** (`cd backend`): nunca `composer update` sin coordinar · nunca `migrate:fresh` con datos que importen

**Frontend** (`cd frontend`): `npm ci` (nunca `update` sin coordinar) · `npm run build` (validar antes de cualquier PR) · `npm run shadcn -- add <componente>`

## Arquitectura

Monolito modular desacoplado (MVC + capa de Services):

React + TS → REST API → Controller → Form Request → Service → Eloquent Model → PostgreSQL (respuesta vía Resource)


- Controllers delgados: reciben el Request, delegan a Services (`app/Services/<Modulo>/`) y devuelven un `Resource`. Nunca lógica de negocio ni queries Eloquent en Controller o Modelo.
- Transacciones (`DB::transaction`) se abren en los Services, no en Controllers.
- Un Service puede inyectar Services de otro módulo; Controllers y Requests nunca se llaman entre módulos.
- `app/Services/` es solo lógica de negocio. Lo transversal (cache, storage, formato de respuesta) va en `app/Support/` (`Support/Cache`, `Support/Storage`, `Support/Http`) — `Support/` nunca depende de `Services/`.
- Redis es infraestructura transversal (cache, sesiones, colas).
- Modelos: nombre de clase en inglés, `protected $table` explícito (tabla en español, ej. `'grupo'`).
- Rutas por módulo en `routes/api/<modulo>.php`, cargadas desde `routes/api.php`.
- Frontend: `components/ui` (primitivas shadcn — revisar antes de crear una nueva), `components/layout`, `components/common`, `features/<nombre>/` (cada feature con components/pages/services/hooks/types propios, expuestos solo vía su `index.ts` — un feature nunca importa de rutas internas de otro). Alias `@/*` → `src/*`. Naming: `PascalCase.tsx` (componentes), `useNombre.ts` (hooks), `nombreService.ts` (servicios), `nombre.types.ts` (tipos). Toda llamada HTTP pasa por `lib/api-client.ts`. Colores solo vía tokens de diseño (`src/index.css`, reglas en `docs/design/sistema-de-color.md`), nunca hex ni paleta por defecto de Tailwind. Tamaños de botones, campos y selectores solo vía la `size` de las primitivas (`docs/design/componentes.md`), nunca alturas escritas a mano.

### Módulos

| Módulo backend | Feature(s) frontend |
|---|---|
| `Security` | `auth`, `users`, `audit-log` |
| `Academic` | `subjects`, `groups`, `students` |
| `Exams` | `exams`, `classrooms`, `assistants` |
| `EntryControl` | `entry-control` |
| `Incidents` | `incidents` |
| `RiskCenter/Academic` | `risk-center/academic` |
| `RiskCenter/Admission` | `risk-center/admission` |
| `Admissions` | `admissions` |

### Central de Riesgo
Dos contextos independientes que **nunca** deben mezclarse ni referenciarse entre sí (ni en Services ni en features): `RiskCenter/Academic` (estudiantes) y `RiskCenter/Admission` (postulantes).

## Estándares del equipo

Detalle completo en `.claude/rules/`:
- Ramas: `<tipo>/<identificador>-<descripcion-corta>` (ej. `feature/HU-11-...`, `tech/RNF-02-...`) — antes de crear una rama, cargar el skill `git-branches` (`.claude/skills/git-branches/SKILL.md`)
- `git-commits.md` — formato de commits
- `code-style-backend.md` — PSR-12, idioma, nombres, capas, comentarios

## Reglas rápidas
- `composer.lock` / `package-lock.json` siempre committeados.
- Ramas parten de `develop`, nunca de `main`.
- No commitear `.env`.
- La IA no hace `git commit` ni `git push`, ni crea o fusiona pull requests: los hace la persona. Puede proponer el mensaje del commit.
- La IA nunca figura como autora ni contribuidora: nada de `Co-Authored-By`, «Generated with» ni menciones similares en commits, pull requests o código.
- TypeScript sin `any`, `@ts-ignore` ni `@ts-nocheck`.
- Respetar las versiones de `docs/architecture/stack.md` (servidores de la UMSS): nada de dependencias nuevas o actualizadas, ni sintaxis posterior a PHP 8.0, sin coordinar.