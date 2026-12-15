import type { ReactElement } from 'react'
import { Navigate, Route, Routes, useLocation, useParams, useSearchParams } from 'react-router-dom'
import { LoadingState } from '@/components/common/LoadingState'
import { AppLayout } from '@/components/layout/AppLayout'
import { MyAssignmentsPage, MyAssistantsPage } from '@/features/assistants'
import { ExamAssistantsPage } from '@/features/assistants/pages/ExamAssistantsPage'
import {
  CHANGE_PASSWORD_PATH,
  CambiarContrasenaPage,
  LOGIN_REDIRECT_KEY,
  LoginPage,
  ProtectedRoute,
  resolveDestination,
  useAuth,
  useCurrentUser,
  type Capability,
} from '@/features/auth'
import {
  EntryControlPage,
  LATE_ENTRY_EXAMS_PATH,
  LATE_ENTRY_PATH,
  LateEntryExamsPage,
  LateEntryPage,
  OpenEntryControlsPage,
} from '@/features/entry-control'
import {
  CreateExamPage,
  EditExamPage,
  ExamAttendanceCatalogPage,
  ExamAttendancePage,
  ExamDetailPage,
  AssistantTimersProvider,
  ExamControlPage,
  ExamTimerAlerts,
  ExamTimerCard,
  ExamTimersProvider,
  EXAM_CONTROL_PATH,
  examControlPath,
  examAttendancePath,
  ExamScheduleNotices,
  ExamSchedulesProvider,
  ExamsPage,
  FinalReportPage,
  EXAM_ATTENDANCE_CATALOG_PATH,
  EXAM_ATTENDANCE_DETAIL_PATH,
  ExamHistoryPage,
  ExamReportsPage,
  ExamHistorySummaryPage,
  ExamEligibleListPage,
  RoomDistributionPage,
  ExamPickerPage,
  ASSISTANTS_EXAM_PICKER,
  EDIT_EXAM_PICKER,
} from '@/features/exams'

import {
  GroupAssistantsPage,
  GroupDetailPage,
  GroupEditPage,
  GroupExamsPage,
  MyCoursesPage,
  SubjectGroupsPage,
} from '@/features/groups'
import { ClassroomsPage } from '@/features/classrooms'
import { COLLABORATOR_INVITATIONS_PATH, CollaboratorInvitationsPage } from '@/features/collaborators'
import {
  RectificationRequestsPage,
  RectifyRiskRecordPage,
  RiskCenterPage,
} from '@/features/risk-center/academic'
import { ExceptionalStudentPage } from '@/features/exceptional-students'
import { RosterUploadPage } from '@/features/students'
import {
  AdminSubjectAssignmentsPage,
  AdminSubjectCatalogPage,
  SubjectsPage,
  UnassignSubjectCareerPage,
} from '@/features/subjects'
import {
  CuentaDetallePage,
  ModificarRolPage,
  RegistrarCuentaPage,
  RestablecerContrasenaPage,
} from '@/features/users'
import {
  RegisterStudentBenefitPage,
  IncidentsPage,
  ReportIncidentPage,
} from '@/features/incidents'
import {
  INCIDENTS_REPORT_PATH,
  IncidentsReportPage,
  LEGACY_ALIEN_ATTEMPTS_PATH,
} from '@/features/reports/academic'
import { AuditLogReportPage } from '@/features/reports/security'
import { AuditLogPage } from '@/features/audit-log'
import { IDENTITY_LINK_REQUESTS_PATH, IdentityLinkRequestsPage } from '@/features/identity-link-requests'
import {
  IDENTITY_REGISTRATION_BASE_PATH,
  IDENTITY_REGISTRATION_PATH,
  IdentityRegistrationPage,
} from '@/features/identity-registration'
import { INVITATIONS_PATH, InvitationsPage } from '@/features/invitations'

/** Envuelve una pantalla con la capacidad que exige. Sin sesión redirige al login (ver ProtectedRoute). */
function guarded(capability: Capability | readonly Capability[], element: ReactElement) {
  return <ProtectedRoute capability={capability}>{element}</ProtectedRoute>
}

const examAttendanceRoutes = (
  <>
    <Route
      path={EXAM_ATTENDANCE_CATALOG_PATH}
      element={guarded('examenes.consultar-seguimiento-ingreso', <ExamAttendanceCatalogPage />)}
    />
    <Route
      path={EXAM_ATTENDANCE_DETAIL_PATH}
      element={guarded('examenes.consultar-seguimiento-ingreso', <ExamAttendancePage />)}
    />
  </>
)

const EXAM_CONTROL_CAPABILITIES = ['examenes.controlar-tiempo', 'examenes.gestionar', 'ingreso.operar'] as const

/** «Control del examen» y las rutas de las pantallas que reunió, iguales para docentes y auxiliares. */
const examControlRoutes = (
  <>
    <Route path={EXAM_CONTROL_PATH} element={guarded(EXAM_CONTROL_CAPABILITIES, <ExamControlPage />)} />
    <Route path="/examenes/controlar-tiempo" element={<ExamControlRedirect />} />
    <Route path="/examenes/terminar" element={<ExamControlRedirect />} />
    <Route path="/examenes/en-curso" element={<AttendanceRedirect />} />
    <Route path="/examenes/:examId/en-curso" element={<AttendanceRedirect />} />
  </>
)

/** El reporte de intentos a exámenes ajenos se volvió el de incidencias: la ruta antigua sigue llevando a él. */
const legacyReportRoutes = (
  <Route path={LEGACY_ALIEN_ATTEMPTS_PATH} element={<Navigate to={INCIDENTS_REPORT_PATH} replace />} />
)

function ExamControlRedirect() {
  const [search] = useSearchParams()

  return <Navigate to={examControlPath(search.get('examen') ?? search.get('exam'))} replace />
}

function AttendanceRedirect() {
  const { examId } = useParams()
  const [search] = useSearchParams()
  const id = examId ?? search.get('examen') ?? search.get('exam')

  return <Navigate to={id ? examAttendancePath(id) : EXAM_ATTENDANCE_CATALOG_PATH} replace />
}

/** El cronómetro no se repite sobre «Control del examen», que ya lo muestra; su reloj y su aviso siguen activos. */
function TimerLayout({ sessionScope }: { sessionScope: string }) {
  const { pathname } = useLocation()

  return (
    <>
      <AppLayout dock={pathname === EXAM_CONTROL_PATH ? null : <ExamTimerCard />} />
      <ExamTimerAlerts sessionScope={sessionScope} />
    </>
  )
}

function TeacherLayout() {
  const { estado, usuario } = useAuth()
  const { capabilities } = useCurrentUser()

  if (estado !== 'autenticado' || !usuario || !capabilities.includes('examenes.controlar-tiempo')) return <AppLayout />

  return (
    <ExamTimersProvider key={usuario.id_usuario}>
      <TimerLayout sessionScope={usuario.id_usuario} />
    </ExamTimersProvider>
  )
}

function AssistantLayout() {
  const { estado, usuario } = useAuth()
  const { capabilities } = useCurrentUser()

  if (estado !== 'autenticado' || !usuario || !capabilities.includes('asignaciones.horario')) return <AppLayout />

  return (
    <AssistantTimersProvider key={usuario.id_usuario}>
      <TimerLayout sessionScope={usuario.id_usuario} />
    </AssistantTimersProvider>
  )
}

/**
 * Rutas de la gestión académica del docente.
 *
 * El contexto de trabajo viaja en la URL como par carrera-materia, nunca como
 * materia sola: es lo que permite compartir o recargar una vista sin perderlo.
 */
function DocenteRoutes() {
  return (
    <Routes>
      <Route element={<TeacherLayout />}>
        <Route path="/" element={<Navigate to="/materias" replace />} />
        <Route path="/materias" element={guarded('grupos.gestionar', <SubjectsPage />)} />
        <Route
          path="/carreras/:idCarrera/materias/:idMateria/grupos"
          element={guarded('grupos.gestionar', <SubjectGroupsPage />)}
        />
        <Route path="/mis-cursos" element={guarded('grupos.gestionar', <MyCoursesPage />)} />
        <Route
          path="/mis-auxiliares"
          element={guarded('auxiliares.gestionar', <MyAssistantsPage />)}
        />
        <Route
          path={IDENTITY_LINK_REQUESTS_PATH}
          element={guarded('grupos.gestionar', <IdentityLinkRequestsPage />)}
        />
        <Route
          path="/grupos/:idGrupo"
          element={guarded('grupos.gestionar', <GroupDetailPage />)}
        />

        <Route
          path="/grupos/:idGrupo/examenes"
          element={guarded('examenes.gestionar', <GroupExamsPage />)}
        />
        <Route
          path="/grupos/:idGrupo/auxiliares"
          element={guarded('auxiliares.gestionar', <GroupAssistantsPage />)}
        />
        <Route
          path="/grupos/:idGrupo/editar"
          element={guarded('grupos.gestionar', <GroupEditPage />)}
        />

        <Route
          path="/cargar-nomina"
          element={guarded('grupos.gestionar', <RosterUploadPage />)}
        />
        <Route
          path="/estudiante-excepcional"
          element={guarded('casos-especiales.gestionar', <ExceptionalStudentPage />)}
        />
        <Route path="/grupos/:idGrupo/nomina" element={<RosterUploadRedirect />} />

        <Route
          path="/cursos/:idGrupo"
          element={<CourseDetailRedirect />}
        />

        <Route
          path="/examenes/nuevo"
          element={guarded('examenes.gestionar', <CreateExamPage />)}
        />

        <Route
          path="/examenes/programados"
          element={guarded('examenes.gestionar', <ExamsPage />)}
        />

        <Route
          path="/examenes/reportes"
          element={guarded('examenes.gestionar', <ExamReportsPage />)}
        />

        <Route
          path={COLLABORATOR_INVITATIONS_PATH}
          element={guarded('docentes.invitar', <CollaboratorInvitationsPage />)}
        />

        <Route
          path="/examenes/auxiliares"
          element={guarded('auxiliares.examen', <ExamPickerPage config={ASSISTANTS_EXAM_PICKER} />)}
        />

        <Route
          path="/examenes/editar"
          element={guarded('examenes.gestionar', <ExamPickerPage config={EDIT_EXAM_PICKER} />)}
        />

        <Route
          path="/examenes/:examId/auxiliares"
          element={guarded('auxiliares.examen', <ExamAssistantsPage />)}
        />

        <Route
          path="/examenes/:examId/editar"
          element={guarded('examenes.gestionar', <EditExamPage />)}
        />

        <Route
          path="/examenes/:examId"
          element={guarded('examenes.gestionar', <ExamDetailPage />)}
        />

        <Route
          path="/examenes/:examId/reporte-final"
          element={guarded('examenes.gestionar', <FinalReportPage />)}
        />

        <Route
          path="/examenes/habilitados"
          element={guarded('examenes.cargar-habilitados', <ExamEligibleListPage />)}
        />

        <Route
          path="/examenes/distribucion"
          element={guarded('examenes.distribuir-habilitados', <RoomDistributionPage />)}
        />

        <Route path="/estudiante-beneficio" element={guarded('beneficios.registrar', <RegisterStudentBenefitPage />)} />
        <Route path="/reportar-incidencia" element={guarded('incidencias.registrar', <ReportIncidentPage />)} />
        <Route path="/control-ingreso" element={guarded('ingreso.operar', <OpenEntryControlsPage />)} />
        {examAttendanceRoutes}

        <Route
          path="/examenes/:examId/control-ingreso"
          element={guarded('ingreso.operar', <EntryControlPage />)}
        />

        {examControlRoutes}
        <Route path={LATE_ENTRY_EXAMS_PATH} element={guarded('ingreso.operar', <LateEntryExamsPage />)} />
        <Route path={LATE_ENTRY_PATH} element={guarded('ingreso.operar', <LateEntryPage />)} />

        <Route path="/historial" element={guarded('examenes.gestionar', <ExamHistoryPage />)} />
        <Route path="/historial/:id" element={guarded('examenes.gestionar', <ExamHistorySummaryPage />)} />
        <Route path="/incidencias" element={guarded('incidencias.revisar', <IncidentsPage />)} />
        <Route
          path="/solicitudes-rectificacion"
          element={guarded('riesgo.confirmar_rectificacion', <RectificationRequestsPage />)}
        />
        <Route path={INVITATIONS_PATH} element={guarded('examenes.gestionar', <InvitationsPage />)} />

        <Route
          path="/central-riesgo/:id?"
          element={guarded('riesgo.consultar', <RiskCenterPage />)}
        />
        <Route
          path="/rectificar-registro/:id?"
          element={guarded('riesgo.rectificar', <RectifyRiskRecordPage />)}
        />

        <Route
          path={INCIDENTS_REPORT_PATH}
          element={guarded('administracion.gestionar', <IncidentsReportPage />)}
        />
        {legacyReportRoutes}
        <Route
          path="/reportes/bitacora"
          element={guarded('bitacora.consultar', <AuditLogReportPage />)}
        />
        <Route path="/bitacora" element={guarded('bitacora.consultar', <AuditLogPage />)} />

        <Route path="*" element={<Navigate to="/materias" replace />} />
      </Route>
    </Routes>
  )
}

/**
 * Rutas del auxiliar: la consulta de sus exámenes y del ambiente que el docente le asignó (HU-09)
 * y el control de ingreso de los exámenes donde está habilitado (HU-11).
 */
function AuxiliarRoutes() {
  return (
    <Routes>
      <Route element={<AssistantLayout />}>
        <Route path="/" element={<Navigate to="/mis-examenes" replace />} />
        <Route path="/mis-examenes" element={guarded('ingreso.operar', <MyAssignmentsPage />)} />
        {/* «Mis grupos» de solo lectura: solo el Auxiliar fijo (capacidad propia asignaciones.consultar). */}
        <Route path="/mis-cursos" element={guarded('asignaciones.consultar', <MyCoursesPage />)} />
        <Route path="/grupos/:idGrupo" element={guarded('asignaciones.consultar', <GroupDetailPage />)} />
        <Route path="/estudiante-beneficio" element={guarded('beneficios.registrar', <RegisterStudentBenefitPage />)} />
        <Route path="/reportar-incidencia" element={guarded('incidencias.registrar', <ReportIncidentPage />)} />
        <Route path="/control-ingreso" element={guarded('ingreso.operar', <OpenEntryControlsPage />)} />
        {examAttendanceRoutes}
        <Route
          path="/examenes/:examId/control-ingreso"
          element={guarded('ingreso.operar', <EntryControlPage />)}
        />
        {examControlRoutes}
        <Route path={LATE_ENTRY_EXAMS_PATH} element={guarded('ingreso.operar', <LateEntryExamsPage />)} />
        <Route path={LATE_ENTRY_PATH} element={guarded('ingreso.operar', <LateEntryPage />)} />
        <Route
          path={INCIDENTS_REPORT_PATH}
          element={guarded('administracion.gestionar', <IncidentsReportPage />)}
        />
        {legacyReportRoutes}
        <Route
          path="/reportes/bitacora"
          element={guarded('bitacora.consultar', <AuditLogReportPage />)}
        />
        <Route path="/bitacora" element={guarded('bitacora.consultar', <AuditLogPage />)} />
        <Route path="*" element={<Navigate to="/mis-examenes" replace />} />
      </Route>
    </Routes>
  )
}

/** El detalle del curso pasó de `/cursos/:idGrupo` a `/grupos/:idGrupo`; los enlaces viejos siguen sirviendo. */
function CourseDetailRedirect() {
  const { idGrupo = '' } = useParams()
  const { search } = useLocation()

  return <Navigate to={{ pathname: `/grupos/${encodeURIComponent(idGrupo)}`, search }} replace />
}

/**
 * La carga de nómina pasó de `/grupos/:idGrupo/nomina` a su propia pantalla, `/cargar-nomina`
 * (HU-021 independiente); los enlaces viejos la abren con ese grupo elegido.
 */
function RosterUploadRedirect() {
  const { idGrupo = '' } = useParams()

  return <Navigate to={`/cargar-nomina?grupo=${encodeURIComponent(idGrupo)}`} replace />
}

/**
 * Las URLs anteriores de Materias (`/materias`, `?tab=`, `/materias/asignar`) llevan a la vista de
 * Asignaciones. Solo se conserva `?carrera=`: el resto era de las pestañas y ya no existe.
 */
function AssignmentsRedirect() {
  const [searchParams] = useSearchParams()
  const career = searchParams.get('carrera')

  const target =
    career === null
      ? '/materias/asignaciones'
      : `/materias/asignaciones?carrera=${encodeURIComponent(career)}`

  return <Navigate to={target} replace />
}

/**
 * Rutas de la administración del catálogo institucional.
 *
 * Cuentas, Materias (Asignaciones y Catálogo), Ambientes y la Central de riesgo (consulta y
 * rectificación) tienen pantallas disponibles.
 * Facultades y carreras permanecen pendientes de sus respectivas historias de usuario.
 */
function AdministradorRoutes() {
  return (
    <Routes>
      <Route element={<AppLayout />}>
        <Route path="/" element={<Navigate to="/cuentas/nueva" replace />} />
        <Route path="/cuentas" element={<Navigate to="/cuentas/nueva" replace />} />
        <Route
          path="/cuentas/nueva"
          element={guarded('administracion.gestionar', <RegistrarCuentaPage />)}
        />
        <Route
          path="/cuentas/roles"
          element={guarded('administracion.gestionar', <ModificarRolPage />)}
        />
        <Route
          path="/cuentas/contrasenas"
          element={guarded('administracion.gestionar', <RestablecerContrasenaPage />)}
        />
        <Route
          path="/cuentas/:idUsuario"
          element={guarded('administracion.gestionar', <CuentaDetallePage />)}
        />
        <Route path="/ambientes" element={guarded('administracion.gestionar', <ClassroomsPage />)} />
        <Route path="/materias" element={<AssignmentsRedirect />} />
        <Route path="/materias/asignar" element={<AssignmentsRedirect />} />
        <Route
          path="/materias/asignaciones"
          element={guarded('administracion.gestionar', <AdminSubjectAssignmentsPage />)}
        />
        <Route
          path="/materias/catalogo"
          element={guarded('administracion.gestionar', <AdminSubjectCatalogPage />)}
        />
        <Route
          path="/catalogo/desvincular-materia"
          element={guarded('administracion.gestionar', <UnassignSubjectCareerPage />)}
        />
        <Route
          path="/central-riesgo/:id?"
          element={guarded('riesgo.consultar', <RiskCenterPage />)}
        />
        <Route
          path="/rectificar-registro/:id?"
          element={guarded('riesgo.rectificar', <RectifyRiskRecordPage />)}
        />
        <Route
          path={INCIDENTS_REPORT_PATH}
          element={guarded('administracion.gestionar', <IncidentsReportPage />)}
        />
        {legacyReportRoutes}
        <Route
          path="/reportes/bitacora"
          element={guarded('bitacora.consultar', <AuditLogReportPage />)}
        />
        <Route path="/bitacora" element={guarded('bitacora.consultar', <AuditLogPage />)} />

        <Route path="*" element={<Navigate to="/cuentas/nueva" replace />} />
      </Route>
    </Routes>
  )
}

/** Quien ya tiene sesión no necesita el formulario: vuelve a donde iba o a la entrada de su rol. */
function LoginRoute() {
  const { estado, rol } = useAuth()
  const location = useLocation()

  if (estado === 'autenticado') {
    const state = location.state as Record<string, unknown> | null

    return (
      <Navigate to={resolveDestination(state?.[LOGIN_REDIRECT_KEY], rol?.nombre_rol)} replace />
    )
  }

  return <LoginPage />
}

/**
 * Cada área tiene su propio juego de rutas, incluido su destino por defecto.
 *
 * El área sale del rol de la sesión (Administrador → administrador; Auxiliar → auxiliar; Docente →
 * docente; sin sesión → docente). Separarlas evita que una URL de un área caiga en la pantalla
 * de la otra.
 */
function AreaRoutes() {
  const { estado, usuario } = useAuth()
  const { area, capabilities } = useCurrentUser()

  if (area === 'administrador') return <AdministradorRoutes />
  const assistant = area === 'auxiliar'
  const routes = assistant ? <AuxiliarRoutes /> : <DocenteRoutes />
  const canReadSchedule = capabilities.includes(
    assistant ? 'asignaciones.horario' : 'examenes.consultar-horario'
  )
  if (estado !== 'autenticado' || !usuario || !canReadSchedule) return routes

  return (
    <ExamSchedulesProvider key={`${usuario.id_usuario}-${area}`} sessionScope={usuario.id_usuario}
      audience={assistant ? 'assistant' : 'teacher'}>
      {routes}
      <ExamScheduleNotices />
    </ExamSchedulesProvider>
  )
}

/**
 * Con la contraseña temporal pendiente (HU-001) la sesión solo sirve para cambiarla: cualquier otra
 * ruta, incluido /login, vuelve aquí. Escribir otra URL a mano tampoco la abre.
 */
function PasswordChangeRoutes() {
  return (
    <Routes>
      <Route path={CHANGE_PASSWORD_PATH} element={<CambiarContrasenaPage />} />
      <Route path="*" element={<Navigate to={CHANGE_PASSWORD_PATH} replace />} />
    </Routes>
  )
}

export function AppRouter() {
  const { estado, usuario } = useAuth()

  // Con un token guardado no se pinta nada hasta saber si sigue vivo: así la recarga de una
  // sesión válida no muestra por un instante la pantalla equivocada.
  if (estado === 'verificando') {
    return <LoadingState rows={3} label="Verificando la sesión" />
  }

  if (estado === 'autenticado' && usuario?.debe_cambiar_contrasenia) {
    return <PasswordChangeRoutes />
  }

  return (
    <Routes>
      <Route path="/login" element={<LoginRoute />} />
      {/* HU-069: página pública del enlace personal; sin token válido lleva al login. */}
      <Route path={IDENTITY_REGISTRATION_PATH} element={<IdentityRegistrationPage />} />
      <Route path={IDENTITY_REGISTRATION_BASE_PATH} element={<IdentityRegistrationPage />} />
      <Route path="/*" element={<AreaRoutes />} />
    </Routes>
  )
}
