# Auditoría: rutas, pantallas y menú

Fuentes: `frontend/src/app/router/AppRouter.tsx` y `frontend/src/components/layout/navigation.ts`
(`develop`, `f3d75642`).

- Cada rol usa uno de tres juegos de rutas, según su área (`AreaRoutes`): Administrador, Docente
  (incluye al Docente invitado) y Auxiliar (incluye al Auxiliar temporal). Una URL de un área nunca
  abre una pantalla de otra.
- El menú se filtra por capacidad (`visibleSections`). Las entradas sin destino aparecen deshabilitadas
  con el aviso «Disponible próximamente».
- Las columnas «Cap.» y «Cap. ítem» indican la capacidad que exige la ruta o la entrada del menú.

## Rutas públicas o de sesión

| Ruta | Pantalla | Nota | Capítulo |
|---|---|---|---|
| `/login` | LoginPage | Con sesión abierta, redirige a la pantalla de inicio del rol | 4 |
| `/cambiar-contrasena` | CambiarContrasenaPage | Única ruta disponible mientras la contraseña temporal está pendiente | 4 |
| `IDENTITY_REGISTRATION_PATH` (con token) y su ruta base | IdentityRegistrationPage | Pública: el estudiante registra su identidad desde el enlace del correo | Ap. A |

## Administrador (`AdministradorRoutes`)

| Sección del menú | Entrada | Ruta | Cap. | Pantalla | Cap. del manual |
|---|---|---|---|---|---|
| Cuentas y roles | Registrar cuenta nueva | `/cuentas/nueva` | administracion.gestionar | RegistrarCuentaPage | 5 |
| Cuentas y roles | Modificar rol | `/cuentas/roles`, `/cuentas/:idUsuario` | administracion.gestionar | ModificarRolPage, CuentaDetallePage | 5 |
| Catálogo académico y ambientes | Catálogo académico | `/materias/catalogo` | administracion.gestionar | AdminSubjectCatalogPage | 5 |
| Catálogo académico y ambientes | Registrar facultad | — (deshabilitada) | administracion.gestionar | — | 5 (se menciona) |
| Catálogo académico y ambientes | Registrar carrera | — (deshabilitada) | administracion.gestionar | — | 5 (se menciona) |
| Catálogo académico y ambientes | Registrar materia | — (deshabilitada) | administracion.gestionar | — | 5 (se menciona) |
| Catálogo académico y ambientes | Asignar materia a carrera | `/materias/asignaciones` | administracion.gestionar | AdminSubjectAssignmentsPage | 5 |
| Catálogo académico y ambientes | Desvincular materia de carrera | `/catalogo/desvincular-materia` | administracion.gestionar | UnassignSubjectCareerPage | 5 |
| Catálogo académico y ambientes | Registrar ambiente | `/ambientes` | administracion.gestionar | ClassroomsPage | 5 |
| Central de riesgo | Consultar central | `/central-riesgo/:id?` | riesgo.consultar | RiskCenterPage | 5 |
| Central de riesgo | Rectificar registro de la central | `/rectificar-registro/:id?` | riesgo.rectificar | RectifyRiskRecordPage | 5 / 9 |
| Historial, auditoría y reportes | Bitácora | `/bitacora` | bitacora.consultar | AuditLogPage | 5 |
| Historial, auditoría y reportes | Generar reporte de bitácora | `/reportes/bitacora` | bitacora.consultar | AuditLogReportPage | 5 |
| Historial, auditoría y reportes | Reporte intentos a exámenes ajenos | `/reportes/intentos` | administracion.gestionar | AlienAttemptsReportPage | 5 |

Redirecciones: `/` y `/cuentas` llevan a `/cuentas/nueva`; `/materias` y `/materias/asignar` llevan a
`/materias/asignaciones`; cualquier otra ruta vuelve a `/cuentas/nueva`.

## Docente y Docente invitado (`DocenteRoutes`)

Capítulo del manual: 6 (Docente) y 8 (Docente invitado).

En el Docente invitado, el menú oculta las entradas cuyas capacidades no tiene (ver
`roles-y-capacidades.md`).

| Sección del menú | Entrada | Ruta | Cap. ítem | Pantalla | Insignia |
|---|---|---|---|---|---|
| Grupos académicos y nóminas | Materias | `/materias`, `/carreras/:idCarrera/materias/:idMateria/grupos` | grupos.gestionar | SubjectsPage, SubjectGroupsPage | |
| Grupos académicos y nóminas | Mis grupos | `/mis-cursos`, `/grupos/:idGrupo`, `/grupos/:idGrupo/editar`, `/grupos/:idGrupo/examenes`, `/grupos/:idGrupo/auxiliares` | grupos.gestionar | MyCoursesPage, GroupDetailPage, GroupEditPage, GroupExamsPage, GroupAssistantsPage | |
| Grupos académicos y nóminas | Cargar nómina de estudiantes | `/cargar-nomina` | grupos.gestionar | RosterUploadPage | |
| Grupos académicos y nóminas | Mis auxiliares | `/mis-auxiliares` | auxiliares.gestionar | MyAssistantsPage | |
| Grupos académicos y nóminas | Solicitar registro previo | `/registro-previo` | grupos.gestionar | IdentityLinkRequestsPage | |
| Preparación de exámenes | Programados | `/examenes/programados`, `/examenes/:examId`, `/examenes/:examId/reporte-final` | examenes.gestionar | ExamsPage, ExamDetailPage, FinalReportPage | |
| Preparación de exámenes | Registrar examen | `/examenes/nuevo` | examenes.gestionar | CreateExamPage | |
| Preparación de exámenes | Editar examen | `/examenes/editar`, `/examenes/:examId/editar` | examenes.gestionar | ExamPickerPage, EditExamPage | |
| Preparación de exámenes | Habilitar auxiliar para el examen | `/examenes/auxiliares`, `/examenes/:examId/auxiliares` | auxiliares.examen | ExamPickerPage, ExamAssistantsPage | |
| Preparación de exámenes | Invitar docentes colaboradores | `/colaboradores/invitar` | docentes.invitar | CollaboratorInvitationsPage | |
| Preparación de exámenes | Invitaciones recibidas | `/invitaciones` | examenes.gestionar | InvitationsPage | pendingInvitations |
| Preparación de exámenes | Cargar lista de habilitados | `/examenes/habilitados` | examenes.cargar-habilitados | ExamEligibleListPage | |
| Preparación de exámenes | Distribuir habilitados | `/examenes/distribucion` | examenes.distribuir-habilitados | RoomDistributionPage | |
| Control de ingreso y examen en curso | Control de ingreso | `/control-ingreso`, `/examenes/:examId/control-ingreso` | ingreso.operar | OpenEntryControlsPage, EntryControlPage | |
| Control de ingreso y examen en curso | Seguimiento de ingreso | `/examenes/seguimiento-ingreso`, `/examenes/:examId/seguimiento-ingreso` | examenes.consultar-seguimiento-ingreso | ExamAttendanceCatalogPage, ExamAttendancePage | |
| Control de ingreso y examen en curso | Controlar tiempo del examen | `/examenes/controlar-tiempo` | examenes.controlar-tiempo | ExamTimerPage | |
| Control de ingreso y examen en curso | En curso | `/examenes/en-curso`, `/examenes/:examId/en-curso` | ingreso.operar | InProgressExamsPage, ExamInProgressPage | |
| Control de ingreso y examen en curso | Terminar examen | `/examenes/terminar` | examenes.gestionar | FinishExamsPage | |
| Control de ingreso y examen en curso | Registrar estudiante con retraso | `/retrasos`, `/examenes/:examId/retrasos` | ingreso.operar | LateEntryExamsPage, LateEntryPage | |
| Control de ingreso y examen en curso | Registrar situación excepcional | `/situacion-excepcional` | situaciones.registrar | ExamSituationsPage | |
| Control de ingreso y examen en curso | Registrar estudiante excepcional | `/estudiante-excepcional` | casos-especiales.gestionar | ExceptionalStudentPage | |
| Control de ingreso y examen en curso | Reportar incidencia | `/reportar-incidencia` | incidencias.registrar | ReportIncidentPage | |
| Central de riesgo | Revisar reportes de incidencias | `/incidencias` | incidencias.revisar | IncidentsPage | pendingIncidents |
| Central de riesgo | Central de riesgo | `/central-riesgo/:id?` | riesgo.consultar | RiskCenterPage | |
| Central de riesgo | Solicitudes de rectificación | `/solicitudes-rectificacion` | riesgo.confirmar_rectificacion | RectificationRequestsPage | pendingRectifications |
| Historial de exámenes y reportes | Historial de mis exámenes | `/historial`, `/historial/:id` | examenes.gestionar | ExamHistoryPage, ExamHistorySummaryPage | |
| Historial de exámenes y reportes | Generar reporte de examen | `/examenes/reportes` | examenes.gestionar | ExamReportsPage | |

Elementos que aparecen fuera del menú:
- `ExamTimerCard`: tarjeta flotante con el cronómetro, en todas las pantallas salvo
  `/examenes/controlar-tiempo`, para quien tiene `examenes.controlar-tiempo`.
- `ExamScheduleNotices`: avisos del horario de los exámenes en cualquier pantalla, para quien tiene
  `examenes.consultar-horario`.

Redirecciones: `/` lleva a `/materias`; `/cursos/:idGrupo` lleva a `/grupos/:idGrupo`;
`/grupos/:idGrupo/nomina` lleva a `/cargar-nomina?grupo=…`; cualquier otra ruta vuelve a `/materias`.

## Auxiliar y Auxiliar temporal (`AuxiliarRoutes`)

Capítulo del manual: 7 (el Auxiliar temporal va como nota dentro del capítulo).

El Auxiliar temporal solo tiene `ingreso.operar` e `ingreso.puerta`. No ve las entradas que piden
`asignaciones.consultar`, `situaciones.registrar` ni `incidencias.registrar`.

| Sección del menú | Entrada | Ruta | Cap. ítem | Pantalla |
|---|---|---|---|---|
| Exámenes y grupos | Mis grupos | — (deshabilitada) | asignaciones.consultar | — |
| Exámenes y grupos | Mis exámenes | `/mis-examenes` | ingreso.operar | MyAssignmentsPage |
| Control de ingreso y reportes | Control de ingreso | `/control-ingreso`, `/examenes/:examId/control-ingreso` | ingreso.operar | OpenEntryControlsPage, EntryControlPage |
| Control de ingreso y reportes | Seguimiento de ingreso | `/examenes/seguimiento-ingreso`, `/examenes/:examId/seguimiento-ingreso` | examenes.consultar-seguimiento-ingreso | ExamAttendanceCatalogPage, ExamAttendancePage |
| Control de ingreso y reportes | Registrar situación excepcional | `/situacion-excepcional` | situaciones.registrar | ExamSituationsPage |
| Control de ingreso y reportes | Reportar incidencia | `/reportar-incidencia` | incidencias.registrar | ReportIncidentPage |
| Control de ingreso y reportes | En curso | `/examenes/en-curso`, `/examenes/:examId/en-curso` | ingreso.operar | InProgressExamsPage, ExamInProgressPage |
| Control de ingreso y reportes | Registrar estudiante con retraso | `/retrasos`, `/examenes/:examId/retrasos` | ingreso.operar | LateEntryExamsPage, LateEntryPage |

`AuxiliarRoutes` también define `/reportes/intentos`, `/reportes/bitacora` y `/bitacora`, pero piden
capacidades que ningún Auxiliar tiene, así que nunca se abren. No se documentan.

Redirecciones: `/` lleva a `/mis-examenes`; cualquier otra ruta vuelve a `/mis-examenes`.
