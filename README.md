# SCIEM — Sistema de Control de Ingreso a Exámenes Masivos

SCIEM es un sistema web para el control de ingreso a exámenes universitarios masivos. Permite verificar la identidad y la habilitación del estudiante, registrar el ingreso, seguir el avance del control y gestionar incidencias con trazabilidad durante la evaluación. Corvus Code S.R.L. lo desarrolló para la Universidad Mayor de San Simón en el marco de Taller de Ingeniería de Software (TIS), convocatoria CPTIS-452026-2026.

## Contenido

- [Funcionalidades principales](#funcionalidades-principales)
- [Arquitectura](#arquitectura)
- [Estructura del repositorio](#estructura-del-repositorio)
- [Stack tecnológico](#stack-tecnológico)
- [Entornos y despliegue](#entornos-y-despliegue)
- [Instalación y ejecución local](#instalación-y-ejecución-local)
- [Datos ficticios de QA](#datos-ficticios-de-qa)
- [Pruebas](#pruebas)
- [Convenciones y flujo de trabajo](#convenciones-y-flujo-de-trabajo)
- [Documentación y transferencia](#documentación-y-transferencia)
- [Licenciamiento](#licenciamiento)
- [Empresa](#empresa)

## Funcionalidades principales

- **Control y seguimiento del ingreso.** Búsqueda y verificación del estudiante, validación de habilitación y ambiente, registro o rechazo del ingreso, ingreso con retraso y seguimiento del avance.
- **Identidad estudiantil.** Solicitud y envío de enlaces de registro previo, registro de CI y fotografía y protección de los datos de identidad.
- **Incidencias y Central de Riesgo Académica.** Registro y revisión de incidencias con evidencia, consulta de antecedentes y rectificación de registros.
- **Gestión de exámenes.** Programación, cronómetro, ampliación de horario y finalización. La preparación incluye grupos, ambientes, docentes colaboradores, auxiliares ordinarios y temporales, listas de habilitados, distribución por ambientes y estudiantes excepcionales.
- **Gestión académica.** Catálogo, períodos, asignación de materias a carreras, grupos y carga de nóminas en CSV o XLSX (HU-021).
- **Cuentas y seguridad.** Autenticación con Sanctum, gestión y estado de cuentas, roles, permisos por capacidad y bitácora de operaciones.
- **Historial y reportes.** Historial de exámenes, reporte final, reportes de incidencias y bitácora con exportación a PDF y Excel.

Admisiones y Central de Riesgo de Admisión conservan puntos de extensión. El flujo operativo de esta entrega es el control de ingreso a exámenes académicos.

## Arquitectura

SCIEM es un monolito modular con cliente y API desacoplados. El frontend es una SPA en React y TypeScript organizada por funcionalidades. La API REST en Laravel separa controladores, validación, servicios de negocio y persistencia. En el despliegue del repositorio, Apache sirve la SPA compilada y la API desde el mismo origen.

En una operación típica, Laravel resuelve las rutas y sus middleware, y valida el Form Request cuando está declarado antes de ejecutar el método del controlador. El controlador delega en el Service. Cuando hay una respuesta JSON estructurada, el controlador utiliza un Resource o el formato común de respuesta.

```mermaid
flowchart LR
    SPA["React y TypeScript"] --> HTTP["Cliente HTTP"]
    HTTP --> ROUTE["Ruta y middleware de Laravel"]
    ROUTE --> VALID["Form Request cuando aplica"]
    VALID --> CTRL["Método del controlador"]
    CTRL --> SRV["Service del módulo"]
    SRV --> MODEL["Eloquent o consulta de datos"]
    MODEL --> PG[("PostgreSQL")]
    SRV -. "infraestructura transversal" .-> REDIS[("Redis")]
    SRV -- "resultado" --> CTRL
    CTRL --> RES["Resource o respuesta API"]
    RES -- "HTTP / JSON" --> HTTP
```

| Área                          | Backend                          | Funcionalidades del frontend                                                                                |
| ----------------------------- | -------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Seguridad                     | `Security`                       | `auth`, `users`, `audit-log`                                                                                |
| Gestión académica e identidad | `Academic`                       | `subjects`, `groups`, `students`, `identity-link-requests`, `identity-registration`, `exceptional-students` |
| Exámenes                      | `Exams`                          | `exams`, `classrooms`, `assistants`, `collaborators`, `invitations`                                         |
| Ingreso e incidencias         | `EntryControl`, `Incidents`      | `entry-control`, `incidents`                                                                                |
| Riesgo y reportes             | `RiskCenter/Academic`, `Reports` | `risk-center/academic`, `reports`                                                                           |

Las vistas de control de ingreso, seguimiento y horario oficial consultan periódicamente la API. El [ADR 0001](docs/architecture/decisions/0001-actualizacion-en-tiempo-real-por-consulta-periodica.md) recoge la decisión, el sondeo del horario oficial (HU-047) y el criterio de rendimiento (RNF-14). El [mapa de arquitectura](docs/architecture/overview.md) amplía las responsabilidades por capa.

## Estructura del repositorio

Árbol resumido de directorios y archivos versionados en esta versión.

```text
.
├── backend/
│   ├── app/
│   │   ├── Console/        # Comandos y tareas programadas
│   │   ├── Http/           # Controllers, Requests, Resources y Middleware
│   │   ├── Models/         # Modelos Eloquent
│   │   ├── Policies/       # Autorización
│   │   ├── Services/       # Lógica por módulo
│   │   └── Support/        # Utilidades transversales
│   ├── config/
│   ├── database/           # data, factories, migrations, schema y seeders
│   ├── resources/          # Vistas y recursos de reportes
│   ├── routes/             # api.php carga los archivos de api/
│   └── tests/              # Feature, Unit y utilidades de pruebas
├── frontend/
│   ├── public/             # Recursos estáticos y plantillas
│   └── src/
│       ├── app/            # Aplicación y enrutador
│       ├── components/     # ui, layout y common
│       ├── config/         # Configuración del cliente
│       ├── features/       # Páginas, servicios y pruebas por funcionalidad
│       ├── hooks/          # Hooks compartidos
│       ├── lib/            # Cliente HTTP y otras utilidades
│       └── test/           # Configuración y utilidades de pruebas
├── deployment/docker/     # Compose de desarrollo, imágenes y scripts
├── docs/                  # Contratos, arquitectura, datos, diseño y operación
├── docker-compose.yml      # Manifiesto autónomo en la rama de entrega
└── mise.toml               # Versión de Node.js para desarrollo
```

## Stack tecnológico

Use los lockfiles y las versiones indicadas. El [stack del proyecto](docs/architecture/stack.md) describe el marco de compatibilidad.

| Componente                    | Versión                                                               | Evidencia                                                                       |
| ----------------------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| PHP y Composer                | PHP 8.0.30, Composer 2.9.6                                            | Dockerfiles de desarrollo y despliegue                                          |
| Laravel y PHPUnit             | Laravel 8.83.29, PHPUnit 9.6.36                                       | Resueltos en [composer.lock](backend/composer.lock). Eloquent viene con Laravel |
| Apache                        | Apache HTTP Server 2.4.62                                             | Dockerfile de despliegue                                                        |
| PostgreSQL                    | 15.0 en desarrollo y en el ejemplo autónomo                           | Manifiesto de desarrollo y plantilla autónoma. Webtis tiene un perfil separado  |
| Redis                         | 7.4.3                                                                 | Compose de desarrollo y valores de ejemplo                                      |
| Node.js y npm                 | Node.js 22.23.2, npm 10.9.8                                           | mise.toml para Node.js y comprobaciones del Dockerfile                          |
| React y herramientas frontend | React y React DOM 18.3.1, TypeScript 5.7.3, Vite 6.4.3 y Vitest 3.2.7 | Declarados y resueltos en los manifests del frontend                            |
| Estilos                       | Tailwind CSS y @tailwindcss/vite 4.3.3, tw-animate-css 1.4.0          | Declarados y resueltos en el frontend e importados en el build                  |
| Componentes e iconos          | shadcn CLI 4.21.0, Radix UI 1.6.7, Lucide React 1.45.0 y cmdk 1.1.1   | Declarados y resueltos en [package-lock.json](frontend/package-lock.json)       |
| Variantes y clases            | class-variance-authority 0.7.1 y cn 0.3.0                             | Resueltas en el lockfile e importadas por las primitivas                        |
| Fuentes                       | @fontsource-variable/inter 5.1.1 y @fontsource/poppins 5.1.1          | Resueltas en el lockfile del frontend                                           |

### Componentes y tema

[components.json](frontend/components.json) configura shadcn/ui con el estilo `radix-nova`. La CLI genera componentes durante el desarrollo. Los [componentes versionados](frontend/src/components/ui/) derivan de shadcn/ui y se adaptan a SCIEM. Por ejemplo, el [formulario de exámenes](frontend/src/features/exams/components/CreateExamContainer.tsx) usa `Button` y `Dialog`, y [Dialog](frontend/src/components/ui/dialog.tsx) se apoya en primitivas de Radix. [Command](frontend/src/components/ui/command.tsx) usa cmdk y la [vista de cuentas](frontend/src/features/users/pages/RegistrarCuentaPage.tsx) usa iconos Lucide. Las [pestañas](frontend/src/components/ui/tabs.tsx) usan class-variance-authority y cn para las variantes y clases.

[Vite](frontend/vite.config.ts) aplica el plugin de Tailwind. La [hoja de estilos](frontend/src/index.css) importa tw-animate-css, los estilos de shadcn y las fuentes Inter y Poppins. También define los tokens semánticos de los temas claro y oscuro. Consulte las [reglas de los componentes](docs/design/componentes.md) y el [sistema de color](docs/design/sistema-de-color.md).

## Entornos y despliegue

| Perfil                             | Configuración del repositorio                                                                 | Servidor PostgreSQL y cliente de respaldos                                                                                              |
| ---------------------------------- | --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| Desarrollo                         | Instalación local directa o [Compose de desarrollo](deployment/docker/docker-compose.dev.yml) | Base local de desarrollo, base descartable de QA y una segunda base descartable para PHPUnit                                            |
| Despliegue autónomo                | [Compose de esta rama](docker-compose.yml), con `app-init`, PostgreSQL propio y Redis         | El ejemplo usa servidor 15.0. El [Dockerfile de esta rama](deployment/docker/apache/Dockerfile) incorpora `pg_dump` y `pg_restore` 15.0 |
| Despliegue institucional en Webtis | Manifiesto de `main`, con `corvus-init` y PostgreSQL externo                                  | El Dockerfile de `main` instala `pg_dump` y `pg_restore` de la familia 18 por RNF-04. Esta fijación corresponde al cliente de la imagen |

La versión 18.6 de Webtis es un dato del equipo. El repositorio permite comprobar la familia del cliente en `main`, y el operador debe confirmar la versión del servidor y la imagen efectiva antes de aplicar el procedimiento institucional. La [guía del despliegue autónomo](deployment/docker/PRODUCCION.md) y la [guía de respaldo y restauración](docs/database/respaldo-y-restauracion.md) son referencias para sus perfiles documentados.

Durante el desarrollo se utilizó una base compartida en Supabase. Ese antecedente explica valores de ejemplo históricos, como `DB_HOST` en `backend/.env.example`. Para desarrollo y QA, configure una conexión local propia. Las bases institucionales se gestionan mediante el procedimiento aprobado por su operador. Los cambios de esquema se entregan como migraciones.

## Instalación y ejecución local

Se necesita Git, las herramientas del [stack](#stack-tecnológico) e instancias locales de PostgreSQL y Redis para la configuración documentada de control de ingreso. En instalación directa habilite las extensiones que pide Composer, además de PDO para PostgreSQL, BCMath, ZIP, GD con JPEG y phpredis según el [Dockerfile de desarrollo](deployment/docker/php/Dockerfile). La [guía de desarrollo con Docker](deployment/docker/README.md) detalla el perfil en contenedores.

### Backend

1. Desde la raíz del repositorio, entre en `backend/` y ejecute `composer install` con el lockfile existente. Si aún no tiene `.env`, créelo a partir de `.env.example`.
2. Configure PostgreSQL y Redis locales en `backend/.env`. Sustituya cualquier valor histórico de Supabase, configure `APP_URL` y `SCIEM_FRONTEND_URL` para sus direcciones locales y use `MAIL_MAILER=log` para evitar envíos reales. Genere `APP_KEY` con `php artisan key:generate`. Genere las claves locales de [protección del CI](docs/security/ci-cifrado.md) con `php artisan sciem:claves-ci`, guárdelas en `.env` y use `php artisan sciem:verificar-claves-ci` para comprobarlas.
3. En el mismo entorno desde el que ejecutará Artisan, ejecute `php artisan config:clear` si hay configuración en caché. Consulte `current_database()`, `inet_server_addr()` e `inet_server_port()` mediante la conexión efectiva de Laravel y contraste la base y la instancia con la instalación local que preparó. Compruebe también la instancia Redis cuando el perfil la use. Prepare el [entorno descartable de QA](#datos-ficticios-de-qa) por separado.
4. Para una base de desarrollo nueva y verificada, ejecute desde `backend/`:

    ```bash
    php artisan migrate
    php artisan db:seed
    php artisan serve
    ```

    La API local de Artisan escucha por defecto en `http://localhost:8000`. Consulte la [guía de esquema](docs/database/migracion-base.md) para el tratamiento de bases que ya contienen datos.

Con Docker, ejecute primero los pasos de configuración en contenedores de ejecución puntual derivados de `app`, desde la raíz del repositorio. El servicio `app` requiere las claves de CI antes de iniciarse. Desde `app`, use los destinos internos `postgres:5432` y `redis:6379`. Verifique la conexión efectiva y siga el orden de migraciones y seeders indicado arriba. Prepare `.env.testing` por separado antes de ejecutar pruebas.

La cuenta administrativa humana se aprovisiona aparte de la cuenta técnica. Con el servicio de desarrollo `app` ya iniciado, ejecute desde la raíz del repositorio la utilidad interactiva de alta para una base local verificada:

```bash
docker compose -f deployment/docker/docker-compose.dev.yml exec app \
  php /var/www/sciem/deployment/docker/scripts/bootstrap-admin.php
```

El [script](deployment/docker/scripts/bootstrap-admin.php) busca el backend en `/var/www/sciem/backend`. Para el despliegue autónomo, consulte su [procedimiento de inicialización](deployment/docker/PRODUCCION.md#primera-instalación-en-una-base-vacía). Para procesos automáticos consulte la [guía local del planificador](deployment/docker/README.md#apertura-automática-de-ingreso). En desarrollo directo, `php artisan schedule:list` lista las tareas y `php artisan schedule:work` ejecuta el planificador desde `backend/`. En Docker, el servicio `scheduler` se activa mediante su perfil y fija la conexión a la base local del Compose. En ambos casos, compruebe PostgreSQL, Redis y su configuración efectiva antes de activar tareas que cambian estados.

### Frontend

Desde la raíz del repositorio:

```bash
cd frontend
npm ci
npm run dev
```

Vite sirve la SPA en `http://localhost:5173` y reenvía `/api` al backend de desarrollo. `VITE_API_PROXY_TARGET` permite cambiar el destino local. La base de API por defecto es `/api`. Mantenga la SPA y la API bajo el origen de Vite en el navegador para que el inicio de sesión use la cookie de SCIEM. `SESSION_SECURE_COOKIE=false` corresponde al HTTP local. Use HTTPS y la configuración aprobada para el perfil institucional. Los ejemplos están en [`frontend/.env.example`](frontend/.env.example).

## Datos ficticios de QA

> **Datos ficticios de QA.** Úselos exclusivamente en entornos locales, aislados y descartables, con una base
> propia para cada entorno. Nunca ejecute los seeders de QA sobre producción ni en bases institucionales o compartidas.

Cada entorno carga su propia copia del mismo conjunto: cada valor está escrito a mano en `backend/database/seeders/TestData/` (sin Faker), incluidos los ids y los uuid. Cargarlos dos veces no duplica nada: cada tabla se escribe con *upsert* por clave primaria y el historial de roles de las cuentas de prueba se restablece a su estado original.

### Preparar la base y cargar los datos

1. Cree una base local vacía, aislada y descartable, por ejemplo `sciem_demo`. En `backend/.env`, configure la
   conexión a esa instancia local (`DB_HOST`, `DB_PORT` y `DB_DATABASE=sciem_demo`) y use `APP_ENV=local`
   (o `development`). Conserve este valor que ya trae `.env.example`:

    ```dotenv
    SCIEM_USUARIO_PRUEBA=00000000-0000-4000-8000-000000000001
    ```

    El período vigente se guarda en `gestion_periodo.vigente`. Consulte la [guía de períodos](docs/database/periodo-vigente.md) para cambiarlo.

    > `SCIEM_DOCENTE_FIJO_ID` **ya no existe** (RNF-02): el usuario que actúa es el autenticado con su token. Un `.env` anterior que todavía la tenga no se rompe: la variable se ignora. `SCIEM_USUARIO_PRUEBA` identifica la cuenta técnica de las operaciones sin una persona autenticada, incluidas las de seeders y tareas del planificador. Consulte [SystemActor y usuario actual](docs/architecture/usuario-actual.md).

2. Entre en `backend/` (`cd backend`) en el mismo entorno donde ejecutará los comandos de Laravel. Si usa una
   configuración en caché, ejecute `php artisan config:clear`. Antes de migrar, verifique el host, el puerto y el
   nombre de la base que Laravel usa efectivamente. Confirme el nombre con `SELECT current_database()` en esa
   misma conexión y compruebe que apunta a su instancia local aislada.

3. Una vez verificada la conexión, ejecute las migraciones y luego cargue los datos de QA
   (ver `docs/database/migracion-base.md`):

    ```bash
    php artisan migrate
    php artisan db:seed --class="Database\Seeders\TestData\TestDataSeeder"
    ```

   Si la base ya tiene datos creados a mano con los mismos códigos (por ejemplo la carrera `SIS` o la gestión
   `2026` con otro ID), el seeder se detiene sin escribir nada y explica el conflicto.

El seeder no está registrado en `DatabaseSeeder`, así que `php artisan db:seed` a secas no lo carga. Se niega a correr con cualquier `APP_ENV` que no sea `local` o `development` y rechaza expresamente la base `sciem_test`, incluso en entorno local. La suite construye su propio esquema y nunca usa estos datos. También ejecuta `RoleSeeder`, `ActionSeeder` y `ExamTypeSeeder`, que son idempotentes.

**Guarda de host.** Los seeders de QA escriben IDs fijos con `upsert` y rechazan conexiones cuyo `DB_HOST` no sea
`postgres`, `127.0.0.1` o `localhost` (ver «Seeders: para qué sirve cada uno»). La guarda solo comprueba el nombre
del host. Un túnel o un proxy puede apuntar a otra instancia incluso con uno de esos valores, así que debe
verificar el destino efectivo antes de cargar los datos.

### Verificar la carga

El seeder deja activo el período `2/2026` (9303). La API y los comandos deben usar la misma base local. Configure la base de QA en el `.env` del backend que atiende las peticiones y compruebe la conexión desde ese proceso. Si proporciona `DB_DATABASE` solo como variable del proceso al lanzar `php artisan serve`, use `--no-reload` para conservarla en el servidor de desarrollo.

| Conjunto             | Registros del fixture                                                                     |
| -------------------- | ----------------------------------------------------------------------------------------- |
| Catálogo de QA       | 8 materias y 15 pares materia-carrera. La muestra de asignaciones añade 1 materia y 1 par |
| Grupos y estudiantes | 11 grupos y 24 estudiantes. El escenario de riesgo añade 1 estudiante                     |
| Exámenes             | 8 exámenes                                                                                |
| Incidencias y riesgo | 11 intentos, 9 reportes y 5 registros de la Central de Riesgo                             |

Así, el conjunto completo define **9 materias, 16 pares materia-carrera, 11 grupos, 25 estudiantes y 8 exámenes**. Son los registros del fixture. Una base que ya contenga catálogos puede tener más filas. Las cifras de incidencias están cubiertas por [`RiskCenterTestDataSeedingTest`](backend/tests/Feature/Seeders/RiskCenterTestDataSeedingTest.php).

**Exámenes programados.** [`ExamsPage.tsx`](frontend/src/features/exams/pages/ExamsPage.tsx) usa [`useExams`](frontend/src/features/exams/hooks/useExams.ts), que llama a `listScheduledExams` del [servicio de exámenes](frontend/src/features/exams/services/examsService.ts). El cliente solicita `GET /api/examenes?vista=programados` y [la ruta de exámenes](backend/routes/api/exams.php) delega en `ExamController::index`. La [prueba de la página](frontend/src/features/exams/pages/ExamsPage.test.tsx) comprueba la consulta con ese filtro. El listado depende del estado, período y permisos del docente.

### Cuentas ficticias

Use el código SIS y la contraseña de la cuenta del fixture local para ingresar en la pantalla de acceso o mediante `POST /api/auth/login`. Para consultar rutas protegidas con un cliente HTTP, conserve la cookie de sesión en el mismo origen y envíe la cabecera `X-Requested-With: XMLHttpRequest`. El [contrato de autenticación](docs/api/autenticacion.md) explica el inicio de sesión por código SIS (RNF-02), la gestión de cuentas y los formatos de registro.

| Cuenta de prueba                | Nombre ficticio            | Rol vigente y escenario                                                 |
| ------------------------------- | -------------------------- | ----------------------------------------------------------------------- |
| Administrador de prueba         | Valeria Montaño Ríos       | Administrador. Comparte el UUID de la cuenta de sistema de los seeders. |
| Docente con historial de roles  | Marcelo Quiroga Andrade    | Docente con un rol anterior de Auxiliar.                                |
| Docente de Contabilidad General | Rosario Salazar Vidal      | Docente con grupos en el par de Contabilidad General en Administración. |
| Docente sin apellido materno    | Gustavo Rocha              | Docente con asignaciones activas.                                       |
| Primer auxiliar de prueba       | Daniela Ferrufino Soliz    | Auxiliar.                                                               |
| Segundo auxiliar de prueba      | Iván Choque Mamani         | Auxiliar.                                                               |
| Cuenta activa sin rol           | Lucía Terrazas Paz         | Sin rol vigente.                                                        |
| Cuenta deshabilitada            | Óscar Villarroel Gutiérrez | Sin rol vigente. Su asignación anterior de Docente está cerrada.        |

### Escenarios incluidos

Los períodos de prueba son `2/2025` (9301), `1/2026` (9302) y `2/2026` (9303, vigente).
Las fechas de los ocho exámenes son fijas. Si quedan en el pasado, la validación de programación puede
rechazarlas al crear o editar, y el planificador puede cambiar los estados según esas fechas.
`RiskCenterTestDataSeeder` incorpora al estudiante ficticio del caso de riesgo a los grupos 9401 y 9407
y habilita a los dos auxiliares en los exámenes 9805 y 9807.

#### Catálogo, grupos y nóminas

- **Materia compartida por carreras de facultades distintas.** Cálculo I en Sistemas, Informática (FCYT) y
  Economía (FCE) (HU-03).
- **Materia INACTIVA con par activo.** Taller de Sistemas Operativos en Sistemas (HU-03).
- **Par INACTIVO con materia activa.** Base de Datos I en Informática y su grupo 1 (9409) responde 422 en el
  detalle (HU-03).
- **Par sin grupos del docente con historial de roles.** Contabilidad General en Administración, con grupos
  de otro docente (HU-03).
- **Par sin ningún grupo.** Microeconomía en Economía (HU-03).
- **Mismo número de grupo, misma materia, otra carrera.** Grupo 1 de Cálculo I en Sistemas (9401) y en
  Economía (9403) (HU-03).
- **Grupos de otro docente en el mismo par.** Cálculo I en Sistemas: grupo 1 del docente con historial de
  roles y grupo 2 del docente de Contabilidad General (9402), visible en el listado y con 403 en el detalle
  (HU-03).
- **Grupo sin nómina.** Base de Datos I en Sistemas, grupo 1 (9404) (HU-03).
- **Estudiante existente que no está en la nómina de un grupo.** Gabriela Guzmán está fuera del grupo 9401:
  al cargarla se inscribe sin crear otro estudiante (HU-05).
- **Grupo de un periodo anterior.** Cálculo I en Sistemas, grupo 1 del periodo 1-2026 (9410) (HU-03).

#### Cuentas, roles y códigos SIS

- **Cuenta sin rol.** Cuenta activa sin asignación de rol vigente (RNF-01, RNF-02).
- **Cuenta deshabilitada.** Cuenta inactiva con un rol Docente cerrado (RNF-01, RNF-02).
- **Historial de roles de dos tramos.** Docente con una asignación anterior de Auxiliar (RNF-01).
- **Docente con asignaciones activas.** Cualquiera de los tres docentes del conjunto de prueba (RNF-01).
- **Código SIS con cuenta existente.** El código SIS de una cuenta ya presente en la base local de QA
  (HU-01).
- **Código SIS libre y reconocido por el SIS simulado.** Un código que el SIS simulado reconoce y todavía no
  tiene cuenta local (HU-01).
- **Código SIS no reconocido.** Un código ausente del SIS simulado (HU-01).

#### Ambientes y exámenes

- **Ambiente fuera de servicio.** Aula `612` (INACTIVO) (HU-06, HU-07).
- **Tipos de examen Parcial y Final.** `tipo_examen` 9701 y 9702 (categoría REGULAR) (HU-06).
- **Exámenes propios y ajenos en el mismo par.** 9801 del docente con historial de roles y 9803 de otro
  docente, Cálculo I/Sistemas, 15-10-2026 a las 08:00 (HU-06).
- **Misma materia en otra facultad.** 9802, Final Cálculo ECO, 20-11-2026 a las 10:00 (HU-06).
- **Examen cancelado, sin reserva efectiva de horario.** 9804, Base de Datos I/Sistemas, 16-10-2026 a las
  14:00 (HU-06).
- **Estados que bloquean edición y cancelación.** 9805 PROGRAMADO con el control de ingreso abierto, 9806
  EN_CURSO, 9807 FINALIZADO (HU-06).
- **Examen que cruza medianoche.** 9808, Programación/Sistemas, 17-10-2026 de 23:00 a 01:00 (120 minutos)
  (HU-06).

#### Ingreso e incidencias

- **Intento de ingreso rechazado con reporte.** 9901–9909: cada uno originó un reporte (9921–9929) de los
  exámenes 9807 y 9805, controlados por los dos auxiliares de prueba (HU-042).
- **Intento rechazado de un estudiante identificado, sin reporte.** 9910, Diego Delgadillo en el examen 9807
  (HU-042).
- **Intento de un estudiante que no figura en el sistema.** 9911, motivo `NO_ENCONTRADO`, con un código SIS
  no reconocido y sin `id_estudiante` (HU-042).
- **Reportes en los tres estados, con y sin evidencia.** 2 PENDIENTE, 2 RECHAZADO y 5 APROBADO. Los revisa
  el docente con historial de roles. Los que tienen evidencia apuntan a `evidencias/reportes/<id>.<ext>` del
  disco público, donde el seeder deja un archivo mínimo si el path está libre (nunca pisa uno existente)
  (HU-045).
- **Central de riesgo con reincidentes.** 5 filas (9941–9945) de 3 estudiantes y los 4 tipos de falta: José
  Pérez Mamani (id 9525), Camila Camacho y Bruno Balderrama (HU-046).


### Retirar datos de QA

Deje de usar la base aislada y cambie la conexión local a otra base de desarrollo autorizada. Si esa base descartable necesita retirarse, confirme su identidad y solicite la operación a su propietario. Conserve los seeders y archivos versionados para reproducir los escenarios futuros.

### Seeders y cuentas técnicas

| Seeder                                                 | Responsabilidad                                                                                                                                                                                                    |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `UserSeeder`                                           | Crea o actualiza por UUID la cuenta técnica que usa `SystemActor` a partir de `SCIEM_USUARIO_PRUEBA`. Le asigna el código de sistema y un hash de contraseña inutilizable para el ingreso                          |
| `AdministratorAccountSeeder`                           | Asigna el rol Administrador a esa misma cuenta técnica si existe y carece de un rol abierto. La cuenta administrativa humana se aprovisiona por separado                                                           |
| `ActionSeeder`                                         | Registra 48 operaciones por código: 46 propias y 2 mediante `ExamSituationActionSeeder`. [`ActionSeederTest`](backend/tests/Feature/Seeders/ActionSeederTest.php) cubre la cantidad y la repetición sin duplicados |
| `IncidentTypeSeeder`                                   | Agrega los 4 tipos base de falta si faltan                                                                                                                                                                         |
| `RoleSeeder`, `RolePermissionSeeder`, `ExamTypeSeeder` | Mantienen los catálogos de roles, permisos y tipos de examen                                                                                                                                                       |
| `AcademicCatalogSeeder`, `AcademicPeriodSeeder`        | Cargan el catálogo académico y preparan períodos. El último selecciona el período vigente solo si falta                                                                                                            |
| `DatabaseSeeder`                                       | Ejecuta los seeders base, incluidos los de cuenta técnica y catálogos. El conjunto ficticio de QA se carga aparte                                                                                                  |
| `TestDataSeeder`                                       | Carga cuentas y registros ficticios en una base local aislada                                                                                                                                                      |

**Riesgo del fixture local.** El administrador de QA comparte el UUID predeterminado de la cuenta técnica. Volver a ejecutar `UserSeeder`, también llamado por `DatabaseSeeder`, puede sobrescribir su nombre, código SIS y hash. El inicio de sesión rechaza códigos de sistema. Esta coincidencia también afecta la identificación del autor en la bitácora. Para el despliegue, mantenga un UUID técnico distinto del de las cuentas humanas. Consulte el [usuario actual y la cuenta técnica](docs/architecture/usuario-actual.md) y el [contrato de bitácora](docs/api/bitacora.md).

## Pruebas

### Backend con PHPUnit

Configure [`backend/.env.testing.example`](backend/.env.testing.example) como `backend/.env.testing` con una base local descartable llamada `sciem_test`. Limpie la caché de configuración si existe y compruebe desde el entorno `testing` que el host, el puerto, la base y la identidad de PostgreSQL correspondan a su instancia descartable. [`tests/TestCase.php`](backend/tests/TestCase.php) exige ese nombre y un host permitido y reconstruye el esquema `public` al iniciar la suite. Reserve esa base para PHPUnit. **Ejecute las pruebas exclusivamente en esa instancia aislada.**

Desde la raíz del repositorio:

```bash
cd backend
php artisan test
```

### Frontend con Vitest

Vitest usa `jsdom` y la configuración de [`vitest.config.ts`](frontend/vitest.config.ts). Los scripts están en [`package.json`](frontend/package.json). Desde la raíz del repositorio:

```bash
cd frontend
npm ci
npm test
npm run build
```

`npm test` ejecuta Vitest una vez. `npm run test:watch` activa el modo interactivo y `npm run test:coverage` genera cobertura. `npm run build` comprueba tipos y compila la SPA. En las pruebas de interfaz, use las respuestas simuladas del proyecto y mantenga las conexiones institucionales fuera del entorno de pruebas.

## Convenciones y flujo de trabajo

- **Backend.** Form Requests para validar, Services para lógica y transacciones, Resources para respuestas. Pase al Service el actor obtenido en el controlador. Mantenga separados los contextos de riesgo académico y de admisión. Consulte el [estándar de código PHP](.claude/rules/code-style-backend.md).
- **Frontend.** Componentes en PascalCase, hooks `useNombre.ts`, servicios `nombreService.ts` y tipos `nombre.types.ts`. Use `index.ts` como entrada pública de cada funcionalidad, [el cliente HTTP común](frontend/src/lib/api-client.ts) y las primitivas de `components/ui/`. Consulte las [reglas de componentes](docs/design/componentes.md) y los [tokens de color](docs/design/sistema-de-color.md).
- **Dependencias y entorno.** Use `composer install` y `npm ci` con los lockfiles versionados. Mantenga `.env`, `.env.testing` y las credenciales reales fuera de Git.
- **Ramas.** `develop` integra el trabajo ordinario y `main` conserva la línea estable. Use el flujo de integración y los nombres del [estándar de ramas](.claude/skills/git-branches/SKILL.md). Preserve las ramas RNF y las referencias históricas por instrucción del líder.
- **Commits.** Use Conventional Commits con una descripción breve en imperativo español. Añada referencias HU o RNF verificadas cuando expliquen el cambio. El [estándar de commits](.claude/rules/git-commits.md) detalla la convención.

## Documentación y transferencia

- **Arquitectura y decisiones.** [Arquitectura](docs/architecture/overview.md), [versiones](docs/architecture/stack.md), [usuario actual](docs/architecture/usuario-actual.md) y [ADR de sondeo](docs/architecture/decisions/0001-actualizacion-en-tiempo-real-por-consulta-periodica.md).
- **Desarrollo y operaciones.** [Desarrollo con Docker](deployment/docker/README.md), [despliegue autónomo](deployment/docker/PRODUCCION.md), [respaldo y restauración](docs/database/respaldo-y-restauracion.md).
- **Persistencia.** [Esquema y migraciones](docs/database/migracion-base.md), [período vigente](docs/database/periodo-vigente.md), [sesiones](docs/database/sesiones.md), [vigencia de roles](docs/database/vigencia-roles-permisos.md).
- **Autenticación y bitácora.** [Cuentas y autenticación](docs/api/autenticacion.md), [bitácora](docs/api/bitacora.md).
- **Nómina, habilitados y ambientes.** [Nómina](docs/api/nomina.md), [lista de habilitados](docs/api/habilitados.md), [distribución por ambiente](docs/api/distribucion-habilitados.md).
- **Colaboración e ingreso.** [Invitaciones](docs/api/invitaciones-colaboradores.md), [invitaciones recibidas](docs/api/invitaciones-recibidas.md), [auxiliares temporales](docs/api/auxiliares-temporales.md), [estudiantes excepcionales](docs/api/estudiantes-excepcionales.md).
- **Identidad estudiantil.** [Solicitud previa](docs/api/solicitar-registro-previo.md), [registro](docs/api/registro-identidad.md), [protección del CI](docs/security/ci-cifrado.md).
- **Incidencias, riesgo y reportes.** [Reporte de incidencias](docs/api/reporte-incidencias.md), [Central de Riesgo Académica](docs/api/central-riesgo.md), [rectificación](docs/api/rectificacion-riesgo.md), [formato de reportes](docs/reports/formato-estandar.md).
- **Escenarios de QA.** [Carga de habilitados](docs/qa/hu028-carga-habilitados.md), [distribución por ambientes](docs/qa/hu031-distribucion.md).
- **Diseño y marca.** [Componentes](docs/design/componentes.md), [sistema de color](docs/design/sistema-de-color.md), [identidad visual](docs/branding/logo/README.md).

### Entregables

El PETIS §§3.2–3.3 fija la plataforma web del laboratorio y el marco técnico de la instalación. La Parte B §§4.4.2–4.4.3 incluye el código fuente, la estructura del proyecto, los [scripts de base de datos](backend/database/), la documentación técnica y la explicación de instalación y mantenimiento al personal designado. El documento formal de entrega del código fuente acompaña ese traspaso.

El PETIS §3.7 y la Parte B §4.3 contemplan los manuales Técnico, de Usuario y de Instalación en PDF. El Manual de Usuario tiene una versión de trabajo con fuente LaTeX y PDF en `tech/RNF-21-manual-de-usuario`, fuera del árbol de esta rama. La ubicación y versión de los PDF definitivos, el modelo definitivo de base de datos y el informe final de QA quedan pendientes de confirmación en el paquete de entrega. El PETIS §3.6 y la Parte B §4.5 contemplan la capacitación de usuarios y personal técnico.

## Licenciamiento

El 7 de diciembre de 2026, los siete integrantes de Corvus Code S.R.L. aprobaron por unanimidad la distribución del
código propio de SCIEM bajo la [licencia MIT](LICENSE). El equipo conserva internamente la constancia de aprobación.

La licencia MIT excluye los logotipos de Corvus Code S.R.L., los logotipos y la identidad gráfica de SCIEM (incluido Berto),
los nombres, logotipos y símbolos institucionales de la UMSS, las fuentes Inter y Poppins (SIL OFL 1.1) y otros materiales
con licencias o permisos independientes. Consulte [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) para conocer sus
condiciones y los permisos pendientes.

El PETIS §§3.4–3.5 requiere disponer del código fuente para su evolución sin herramientas comerciales obligatorias. El trabajo puede realizarse con Git, PHP, Composer, Node.js y npm. El perfil en contenedores puede usar [Docker Engine](https://docs.docker.com/engine/install/) y [Compose](https://docs.docker.com/compose/install/linux/) en Linux. Los asistentes de código son opcionales. Redis 7.4.3 se distribuye con las opciones RSALv2 o SSPLv1. La revisión de su distribución y encaje con el PETIS forma parte de la decisión de entrega. [Licencias de Redis](https://redis.io/legal/licenses/).

## Empresa

| Campo               | Valor                         |
| ------------------- | ----------------------------- |
| Razón social        | Corvus Code S.R.L.            |
| Representante legal | Carlos Diego Mariscal Segovia |
| Correo              | corvuscodesrl@gmail.com       |
| Consultora TIS      | Leticia Blanco Coca           |
| Convocatoria        | CPTIS-452026-2026             |
