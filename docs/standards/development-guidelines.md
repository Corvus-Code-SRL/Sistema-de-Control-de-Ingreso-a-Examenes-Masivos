# Guía de desarrollo y mantenimiento

## Entorno y dependencias

- Consulte las [versiones del stack](../architecture/stack.md). Mantenga la compatibilidad con PHP 8.0 y las versiones aprobadas para la UMSS. Coordine con el equipo antes de incorporar o actualizar dependencias o de usar sintaxis posterior a PHP 8.0.
- Instale con `composer install` desde `backend/` y `npm ci` desde `frontend/`. Mantenga versionados `composer.lock` y `package-lock.json`. `composer update` y `npm update` requieren coordinación previa.
- El desarrollo local puede hacerse sin Docker. Consulte la [instalación local](../../README.md#instalación-y-ejecución-local), el [perfil Docker de desarrollo](../../deployment/docker/README.md) y los [perfiles de despliegue](../../deployment/docker/PRODUCCION.md). Verifique las versiones del servidor PostgreSQL y del cliente de respaldo según el perfil correspondiente.
- La autoría de los cambios y la ejecución de commits, push, apertura e integración de PR corresponden a los integrantes responsables. Las herramientas de asistencia son opcionales y no figuran como autoras o contribuidoras. Evite incluir `Co-Authored-By` para una herramienta, «Generated with» y menciones equivalentes en commits, PR o código.

## Dónde implementar un cambio

SCIEM es un monolito modular con cliente React y TypeScript desacoplado de la API Laravel. En el flujo habitual, la ruta aplica sus middleware, valida el Form Request cuando se declara y ejecuta el método del Controller. Este delega en un Service. La persistencia usa Eloquent y PostgreSQL y la salida sigue el Resource o formato de respuesta de la API. Consulte el [diagrama del flujo](../../README.md#arquitectura), el [estándar backend](code-style-backend.md) y el [estándar frontend](code-style-frontend.md).

| Módulo backend | Funcionalidades frontend relacionadas |
| --- | --- |
| `Security` | `auth`, `users`, `audit-log` |
| `Academic` | `subjects`, `groups`, `students`, `identity-link-requests`, `identity-registration`, `exceptional-students` |
| `Exams` | `exams`, `classrooms`, `assistants`, `collaborators`, `invitations` |
| `EntryControl` | `entry-control` |
| `Incidents` | `incidents` |
| `RiskCenter/Academic` | `risk-center/academic` |
| `RiskCenter/Admission` | `risk-center/admission` |
| `Admissions` | `admissions` |
| `Reports` | `reports` |

La [arquitectura](../architecture/overview.md#3-backend) también identifica `Maintenance`, encargado de respaldos y tareas de mantenimiento. Redis es infraestructura transversal para caché, sesiones y colas. Mantenga independientes los contextos de riesgo académico (estudiantes) y de admisión (postulantes). Se prohíben las referencias entre ambos, también en Services y features. Mantenga el código transversal en `app/Support/`, sin dependencias hacia `Services/`.

## Seguridad y datos

- Mantenga `.env`, `.env.testing`, credenciales, secretos y datos personales reales fuera del repositorio. Use las plantillas de entorno y datos ficticios para QA.
- En producción, mantenga `APP_DEBUG=false`. Pase el actor a los Services como argumento explícito. Consulte [usuario actual y cuenta de sistema](../architecture/usuario-actual.md), [sesiones](../database/sesiones.md) y [protección del CI](../security/ci-cifrado.md).
- Use `migrate:fresh` exclusivamente en bases locales descartables. Ejecute los seeders de QA solo en entornos locales, aislados y descartables, separados de la base reservada para PHPUnit. Se prohíbe ejecutarlos en producción, bases institucionales o compartidas. Compruebe la conexión efectiva antes de cualquier comando que escriba datos.
- Entregue los cambios de esquema en migraciones y siga el [procedimiento de la migración base](../database/migracion-base.md). Valide y ejecute las migraciones de desarrollo en su instancia local de PostgreSQL. Producción usa PostgreSQL institucional de Webtis y recibe las migraciones mediante el [procedimiento autorizado de despliegue institucional](../../deployment/docker/PRODUCCION.md#perfil-institucional-webtis). Para datos existentes, consulte también [respaldo y restauración](../database/respaldo-y-restauracion.md).

## Revisión antes de un PR

1. Revise el origen y destino de la rama y conserve la trazabilidad con la [convención de ramas](git-branches.md).
2. Mantenga los cambios agrupados en unidades lógicas y use la [convención de commits](git-commits.md), incluidos el límite de título para un PR y las referencias acreditadas. Conserve el formato en el título de la integración por squash.
3. Acompañe cada Historia de Usuario con backend de al menos una prueba funcional que cubra sus criterios. Ejecute la suite completa de PHPUnit solo en la base descartable `sciem_test` con la conexión efectiva verificada. La suite reconstruye el esquema `public`. Consulte el [procedimiento de pruebas](../../README.md#pruebas).
4. Ejecute Vitest en el entorno local de pruebas y valide `npm run build` antes de cualquier PR. Revise las pruebas de interfaz con respuestas simuladas y sin conexiones institucionales. Indique en el PR los conteos de ambas suites.
5. Identifique en el PR las migraciones y los cambios de dependencias, e indique si requieren `composer install` o `npm ci`. Mantenga `vendor` y `node_modules` fuera de Git. Respete las [reglas de datos de QA](../../README.md#datos-ficticios-de-qa) y evite colisiones entre los identificadores de [TestDataIds](../../backend/database/seeders/TestData/TestDataIds.php).

## Fuentes

- `AGENTS.md` y `CLAUDE.md` aportan las reglas de herramientas, dependencias, modularidad y responsabilidad del equipo.
- El [README principal](../../README.md), la [arquitectura](../architecture/overview.md) y el [stack](../architecture/stack.md) aportan el mapa de módulos, los entornos y la verificación local.
- La [guía de usuario actual](../architecture/usuario-actual.md), la [migración base](../database/migracion-base.md) y la [plantilla de PR](../../.github/pull_request_template.md) aportan las convenciones de actor, cambios de esquema y revisión previa.
- El equipo confirmó el uso de instancias PostgreSQL locales durante el desarrollo y de PostgreSQL institucional de Webtis en producción. Supabase quedó como antecedente de configuración inicial.
