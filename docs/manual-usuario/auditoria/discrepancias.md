# Auditoría: notas del equipo frente al código

Cada regla de las notas del equipo (el prompt del manual) comparada con `develop` (`f3d75642`). Cuando no
coinciden, **manda el código**. Estados:

- **Confirmada**: el código hace lo que dice la nota.
- **Distinta**: el código hace otra cosa; se indica qué y dónde.
- **Parcial**: la nota es correcta en parte.
- **No verificable**: no se puede comprobar leyendo el código.

## Roles y acceso

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 1 | Roles: Administrador, Docente, Auxiliar, Docente invitado y Auxiliar temporal | Confirmada | `RoleSeeder`. En el sistema el rol se llama **«Invitado»**; el manual dirá «Docente invitado» |
| 2 | Los estudiantes no inician sesión | Confirmada | No tienen cuenta. Solo usan la página pública de registro de identidad (`/registro-identidad/:token`) |
| 3 | El Docente invitado tiene un código INV#### | Confirmada | `INV[1-9][0-9]{3}`, generado por el sistema (`StoreUserRequest.php:60`) |
| 4 | El código de estudiante tiene 9 dígitos | Parcial | El control de ingreso exige 9; la nómina acepta de 8 a 12 (`sciem.estudiante_cod_sis`); el estudiante excepcional, 8 o 9 |
| 5 | El código administrativo es un prefijo fijo más el CI | Parcial | El código solo pide «letras seguidas de dígitos» (`SisCodeFormat`). Que sea `ADM` + CI es una convención de la universidad, no una regla del sistema |
| 6 | El código docente no tiene un formato fijo | Confirmada | Alfanumérico, de 3 a 15 caracteres |
| 7 | ¿El inicio de sesión distingue mayúsculas? | Confirmada: **no** | `SisCode::normalize` pasa el código a mayúsculas |
| 8 | Solo el Administrador crea usuarios y asigna roles | Confirmada | `administracion.gestionar` |
| 9 | El Docente solo agrega auxiliares existentes a sus grupos o los habilita en un examen | Parcial | Además, el Docente **crea Auxiliares temporales** (HU-067), que son cuentas nuevas sin código SIS |
| 10 | El Docente puede hacer todo lo que hace el Auxiliar | Confirmada | El Docente no tiene `ingreso.puerta` ni `asignaciones.consultar`, pero esas capacidades solo abren las secciones del menú del Auxiliar |
| 11 | El Docente invitado no consulta la Central de riesgo | Confirmada | `risk_center` = Administrador y Docente |
| 12 | El Docente invitado no tiene auxiliares fijos | Confirmada | `group_assistants` = solo Docente. Sí habilita auxiliares por examen y crea Auxiliares temporales |
| 13 | El Docente invitado no agrega estudiantes a los grupos | **Distinta** | Tiene `grupos.gestionar` (`teaching`): puede registrar grupos y **cargar nómina**. Lo que no puede es registrar un **estudiante excepcional** (`special_cases`). **Decisión**: el manual documenta lo que permite el código, incluida la carga de nómina |
| 14 | El Docente invitado acepta invitaciones a otros exámenes | Confirmada | `/invitaciones` pide `examenes.gestionar`, que él tiene. No puede **enviar** invitaciones |
| 15 | Asistente de 3 pasos para registrar cuentas (SIS, nombre, correo y contraseña temporal) | Confirmada | «Código SIS» → «Datos personales» → «Rol de la cuenta». Para el Docente invitado son 2 pasos |
| 16 | El tema sigue al sistema operativo y no hay interruptor | Confirmada | `prefers-color-scheme` en `index.css`; no hay ningún interruptor |
| 17 | La cuenta de sistema es ADM0000X y no inicia sesión | **Distinta** | La cuenta de sistema es `000000000` (`sciem.cuentas_sistema`). «ADM0000X» solo aparece como un ejemplo de reemplazo futuro en `SystemAccounts.php` |

## Ciclo del examen

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 18 | El control de ingreso se abre N minutos antes; el Docente elige de 0 a 30 y por defecto son 10 | **Distinta** | De **0 a 120**, por defecto 10 (`ExamRequest.php:82`, `MAX_OPENING_MINUTES = 120`). Se abre solo (tarea `open-entry-control`) |
| 19 | El examen empieza a la hora programada (EN_CURSO) | Confirmada | Lo inicia la tarea `start-expired-exams` (`tipo_inicio = AUTOMATICO`) |
| 20 | Solo los Docentes inician o terminan un examen | **Distinta** | **Nadie inicia el examen a mano**: empieza solo. Terminarlo sí es del Docente responsable, no del colaborador. El Docente invitado que creó el examen también puede terminarlo |
| 21 | Termina con «Terminar examen» o solo a la hora de fin + 10 min | Confirmada | `margen_cierre_automatico_min` = 10. Además, un examen que nunca se inició se cierra 120 minutos después del fin programado |
| 22 | Se pueden reportar incidencias durante el examen | Confirmada | Solo con el examen EN_CURSO, o desde los rechazos del control de ingreso |
| — | (no está en la nota) Ampliación de horario | Nueva | Una sola vez, de 10, 15, 20 o 30 minutos |
| — | (no está en la nota) Cerrar ingreso ordinario | Nueva | El Docente lo cierra para habilitar el registro con retraso |

## Datos y control de ingreso

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 23 | El CI se guarda cifrado | Confirmada | Cifrado reversible más una huella HMAC (`sciem.identidad`) |
| 24 | El número aparece solo si el CI coincide; si no, «No coincide» | Parcial | La pantalla muestra el CI **que escribió el controlador**, con la marca «· coincide», «· No coincide» o «· sin CI registrado». El CI registrado nunca llega a la pantalla (`VerificationResult.tsx:78`) |
| 25 | Períodos 1 Semestre 1, 2 Semestre 2, 3 Verano, 4 Invierno; el anual (0) no se usa | Confirmada | El 0 no puede ser el período vigente (migración `prevent_annual_period_as_current`) |
| 26 | Los habilitados se cargan desde una plantilla descargable | Confirmada | La plantilla es **CSV** (`/plantillas/nomina-plantilla.csv`), no `.xlsx`. Se aceptan archivos CSV o XLSX |
| 27 | La lista de habilitados se desplaza y no tiene paginación | Confirmada | `EligibleListCurrentTable` usa encabezados fijos. El **seguimiento de ingreso** sí está paginado (50 por página) |
| 28 | Plantillas `.xlsx` en los apéndices | **Distinta** | Solo existe `nomina-plantilla.csv`, con las columnas Estudiante, Apellidos, Nombres y Carrera |

## Central de riesgo

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 29 | Las incidencias necesitan doble confirmación del Docente | Parcial | El Docente revisa y aprueba. «Doble comprobación» en el código significa **reporte + aprobación**; para el Docente es un solo paso de aprobación con una confirmación en el modal |
| 30 | Solo el Administrador rectifica, y solo con el flujo de aprobación | Parcial | Normalmente sí. Pero si el Docente aprobador lleva 180 días o más inactivo, el Administrador puede «Anular registro» **sin confirmación** |
| 31 | La rectificación necesita la aprobación del Docente que aceptó el reporte | Confirmada | Solo ese Docente puede responder |
| 32 | La solicitud vence en una semana, aproximadamente | Confirmada | Exactamente 7 días (`dias_vencimiento`) |
| 33 | El rechazo necesita un motivo obligatorio y puede llevar una imagen opcional | Confirmada | Imagen jpg, png o webp de hasta 5 MB |
| — | Rechazada dos veces | Nueva | No hay tope: después de un rechazo o un vencimiento, el Administrador puede volver a enviar la solicitud |

## Estudiante excepcional y auxiliar temporal

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 34 | Se agrega solo a la lista del examen, no a la nómina del grupo | Confirmada | Aparece como «Caso especial» o «Excepcionales» |
| 35 | Solo el Docente, durante el examen en curso | Confirmada | `special_cases` = solo Docente; «Solo puede registrar estudiantes excepcionales mientras su examen está En curso.» |
| 36 | El estudiante debe tener código SIS | Confirmada | Además, tiene que **existir ya en SCIEM**: «No se encontró a ningún estudiante con este código» |
| 37 | El Auxiliar temporal queda activo hasta las 23:59 del día del examen | Confirmada | `hora_fin` = 23:59:59; la tarea `expire-temporary-assistants` la cierra |

## Bitácora

| # | Nota del equipo | Estado | Lo que dice el código |
|---|---|---|---|
| 38 | El Administrador genera reportes de la Bitácora | Confirmada | En PDF y Excel |

## Menú (diferencias con el de octubre)

- **Nuevas entradas** del Administrador: «Reporte intentos a exámenes ajenos». La entrada «Rectificar
  registro» ahora se llama «Rectificar registro de la central».
- **Nuevas entradas** del Docente:
  - «Solicitar registro previo», «Invitaciones recibidas» (antes «Invitaciones a otros exámenes»).
  - «Cargar lista de habilitados» (antes «Cargar nómina de habilitados»), «Distribuir habilitados».
  - «Controlar tiempo del examen», «En curso», «Registrar situación excepcional», «Reportar incidencia».
  - «Solicitudes de rectificación».
  - «Historial de mis exámenes» y «Generar reporte de examen» (antes «Historial de exámenes y
    reportes»).
- **Nuevas entradas** del Auxiliar: «Seguimiento de ingreso», «Registrar situación excepcional»,
  «Reportar incidencia» y «En curso».
- **Deshabilitada** («Disponible próximamente»): «Mis grupos» del Auxiliar.

## Cambios de develop del 07/12/2026 (manual actualizado)

- «Controlar tiempo del examen», «En curso» y «Terminar examen» se unieron en «Control del examen»
  (`/examenes/control`). El Auxiliar también la tiene; el colaborador no ve el cronómetro ni «Terminar».
- «Reporte intentos a exámenes ajenos» pasó a «Reporte de incidencias» (`/reportes/incidencias`).
- Se quitaron del menú Registrar facultad, Registrar carrera y Registrar materia.
- El Administrador puede deshabilitar y habilitar cuentas desde «Modificar rol».
- Límite conocido (revisado el 07/12/2026 contra el código): en la puerta, `SearchStudentRequest` busca por SIS
  de 3 a 9 dígitos y `VerifyStudentRequest` verifica con SIS de exactamente 9 o con CI; el campo del frontend
  corta a 9 dígitos (`SIS_LENGTH`). En el retraso, `VerifyLateEntryRequest` exige siempre SIS de 9 dígitos: un
  estudiante con código de 8 o de 10 a 12 dígitos (válido en la nómina) no puede registrarse con retraso. El
  manual lo explica (6.6.1, 6.6.2, 11.2); queda como pregunta para el equipo.
- PR #143 (en develop y main): «Restablecer contraseña» (`/cuentas/contrasenas`). Ya no figura entre las
  funciones que no existen; el manual la documenta (5.2.6).

## Funciones que el manual no puede documentar porque no existen

**Decisión**: el manual las omite por completo, sin notas ni avisos. Quedan registradas solo aquí.

- **Cambiar el período vigente desde la interfaz**: lo hacen el despliegue y la tarea automática.
- **Editar o desactivar un ambiente.**
- **Admisiones (postulantes)**: el backend existe, pero no hay pantallas.

## Observaciones de la interfaz para el equipo (no cambian el manual)

- La interfaz mezcla «tú» y «usted» (por ejemplo «Selecciona una carrera» en Asignaciones). El manual
  copia las etiquetas tal como aparecen.
- «Ingrese fechas validas.» no lleva tilde (`useAuditLogReportFilters.ts:74`).
- La consulta al SIS es una simulación (`FakeSisGateway`): solo reconoce seis códigos de prueba.
- `CollaboratorPrivileges.tsx` dice que el colaborador no puede «Iniciar y terminar el examen», pero en
  `develop` nadie inicia el examen a mano.

## Poblado demo (`sciem:poblar-demo`): escrituras directas y límites

El poblado pasa por los Services reales y por las tareas del planificador a una hora simulada
(`Carbon::setTestNow`). Estas son las únicas escrituras directas. Todas tocan solo datos demo y viven en
`backend/database/seeders/Demo/`, nunca en archivos de la aplicación:

- **Fechas que pone la base** (`DemoTimestampFixer`). Doce columnas toman `CURRENT_TIMESTAMP` de
  PostgreSQL y no la hora simulada: `log.fecha_hora`, `central_riesgo.fecha_registro`,
  `reporte_estudiante.fecha_reporte`, `solicitud_rectificacion.fecha_solicitud`,
  `invitacion_examen.fecha_invitacion`, `enlace_registro_identidad.fecha_solicitud`,
  `examen_auxiliar.fecha_habilitacion`, `usuario_rol.fecha_inicio`,
  `docente_inactivo_deteccion.detectado_en`, `identidad_estudiante.fecha_envio`,
  `oferta_academica.fecha_registro` y `grupo_oferta.fecha_registro`. Antes de cada paso se toma una
  marca con `clock_timestamp()`. Al terminar, un `UPDATE` pone la hora simulada solo en las filas con
  fecha igual o posterior a la marca. No se corrigen los pasos de hoy en adelante.
- **Correo institucional** del estudiante (`DemoGroupsSeeder`): la nómina no lo trae y ningún Service
  lo carga. Siempre `nombre.apellido@example.test`.
- **Enlace «Requiere revisión»** (`DemoIdentityLinksSeeder`): token y fecha de envío de ayer sin
  correo, el estado que deja un envío cortado a mitad.
- **`--solo-hoy`** (`DemoTodaySeeder`): borra los exámenes de hoy y sus filas hijas. Antes cierra con
  el Service a sus Auxiliares temporales. Se niega a borrar si hay registros de la Central de riesgo de
  hoy. También borra los enlaces de registro abiertos del grupo demo, pero no los usados.

**Límites**:
- **Período 1/2026**: los Services solo crean ofertas y grupos en el período vigente, y
  `AcademicPeriodAutomationService::advance` solo reemplaza un período vencido. Por eso no se pudo
  volver vigente el 1/2026 sin forzarlo. Los grupos y exámenes «antiguos» (los de Rubén Choque, que
  hacen el caso del aprobador inactivo) quedan en grupos del 2/2026, con fechas de abril de 2026.
- **Bitácora de `--solo-hoy`**: las acciones de los exámenes borrados quedan en la bitácora, porque
  la bitácora no se borra.
- **Detección del aprobador inactivo** (`docente_inactivo_deteccion`): se escribe cuando el
  Administrador abre el registro en la Central de riesgo, no al poblar.
