import {
  AlertTriangle,
  BookOpen,
  BookPlus,
  Building2,
  CalendarCheck,
  CalendarClock,
  CalendarPlus,
  CircleStop,
  ClipboardList,
  ClockAlert,
  DoorOpen,
  FilePenLine,
  FileSearch,
  FileText,
  FileUp,
  FileWarning,
  GraduationCap,
  History,
  KeyRound,
  Landmark,
  Library,
  Link2,
  ListChecks,
  MailCheck,
  MailOpen,
  NotebookPen,
  PlaySquare,
  ScanFace,
  ScanSearch,
  ScrollText,
  ShieldAlert,
  Shuffle,
  SquarePen,
  Timer,
  Unlink,
  UserCheck,
  UserCog,
  UserPlus,
  UserRoundPlus,
  UserStar,
  Users
} from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import type { Capability } from '@/features/auth'

/** Aviso de las entradas cuya pantalla aún no tiene un acceso directo. */
export const DISABLED_REASON = 'Disponible próximamente'

/** Contadores que el menú puede mostrar junto a una entrada; el valor lo aporta quien dibuja. */
export type NavBadge = 'pendingIncidents' | 'pendingInvitations' | 'pendingRectifications'

export interface NavItem {
  /** Estable: lo usan el estado activo, las pruebas y los contadores; nunca el texto visible. */
  id: string
  label: string
  icon: LucideIcon
  /** La misma capacidad que exige la ruta de destino (o la que exigirá, si aún no hay destino). */
  capability: Capability
  /** Sin `to` el destino aún no existe: la entrada se dibuja deshabilitada. */
  to?: string
  /**
   * Patrones de ruta (sintaxis de react-router) que también pertenecen a esta entrada, además de
   * `to` y sus subrutas (que ya cuentan por prefijo): pantallas que cuelgan de otra raíz, como el
   * detalle de un grupo o de un examen.
   */
  matches?: string[]
  badge?: NavBadge
}

export interface NavSection {
  id: string
  label: string
  icon: LucideIcon
  /**
   * Capacidad que da entrada a la sección. Hace falta porque el Docente hereda capacidades del
   * Auxiliar y la Central de riesgo la comparten dos roles: sin ella, las entradas de un perfil
   * dejarían secciones sueltas en el menú de otro.
   */
  capability: Capability
  items: NavItem[]
}

const examAttendanceItem = {
  label: 'Seguimiento de ingreso',
  icon: ClipboardList,
  capability: 'examenes.consultar-seguimiento-ingreso',
  to: '/examenes/seguimiento-ingreso',
  matches: ['/examenes/:examId/seguimiento-ingreso']
} satisfies Omit<NavItem, 'id'>

/**
 * Navegación lateral de todos los roles, como datos.
 *
 * El menú de cada usuario sale de aquí filtrando por sus capacidades (ver `visibleSections`), no
 * por el nombre de su rol: un rol nuevo solo necesita un conjunto de capacidades. Las entradas sin
 * `to` se muestran deshabilitadas hasta que se conecte su pantalla.
 */
export const NAVIGATION: readonly NavSection[] = [
  // ---- Administrador ----
  {
    id: 'admin-accounts',
    label: 'Cuentas y roles',
    icon: Users,
    capability: 'administracion.gestionar',
    items: [
      {
        id: 'admin-register-account',
        label: 'Registrar cuenta nueva',
        icon: UserPlus,
        capability: 'administracion.gestionar',
        to: '/cuentas/nueva'
      },
      {
        id: 'admin-change-role',
        label: 'Modificar rol',
        icon: UserCog,
        capability: 'administracion.gestionar',
        to: '/cuentas/roles',
        matches: ['/cuentas/:idUsuario']
      }
    ]
  },
  {
    id: 'admin-catalog',
    label: 'Catálogo académico y ambientes',
    icon: Landmark,
    capability: 'administracion.gestionar',
    items: [
      {
        id: 'admin-academic-catalog',
        label: 'Catálogo académico',
        icon: Library,
        capability: 'administracion.gestionar',
        to: '/materias/catalogo'
      },
      {
        id: 'admin-register-faculty',
        label: 'Registrar facultad',
        icon: Building2,
        capability: 'administracion.gestionar'
      },
      {
        id: 'admin-register-career',
        label: 'Registrar carrera',
        icon: GraduationCap,
        capability: 'administracion.gestionar'
      },
      {
        id: 'admin-register-subject',
        label: 'Registrar materia',
        icon: BookPlus,
        capability: 'administracion.gestionar'
      },
      {
        id: 'admin-assign-subject',
        label: 'Asignar materia a carrera',
        icon: Link2,
        capability: 'administracion.gestionar',
        to: '/materias/asignaciones'
      },
      {
        id: 'admin-unassign-subject',
        label: 'Desvincular materia de carrera',
        icon: Unlink,
        capability: 'administracion.gestionar',
        to: '/catalogo/desvincular-materia'
      },
      {
        id: 'admin-register-classroom',
        label: 'Registrar ambiente',
        icon: DoorOpen,
        capability: 'administracion.gestionar',
        to: '/ambientes'
      }
    ]
  },
  {
    id: 'admin-risk-center',
    label: 'Central de riesgo',
    icon: ShieldAlert,
    capability: 'administracion.gestionar',
    items: [
      {
        id: 'admin-risk-query',
        label: 'Consultar central',
        icon: ScanSearch,
        capability: 'riesgo.consultar',
        to: '/central-riesgo'
      },
      {
        id: 'admin-risk-rectify',
        label: 'Rectificar registro de la central',
        icon: FilePenLine,
        capability: 'riesgo.rectificar',
        to: '/rectificar-registro',
        matches: ['/rectificar-registro/:id']
      }
    ]
  },
  {
    id: 'admin-audit',
    label: 'Historial, auditoría y reportes',
    icon: History,
    capability: 'administracion.gestionar',
    items: [
      {
        id: 'admin-audit-log',
        label: 'Bitácora',
        icon: ScrollText,
        capability: 'bitacora.consultar',
        to: '/bitacora'
      },
      {
        id: 'admin-audit-report',
        label: 'Generar reporte de bitácora',
        icon: FileText,
        capability: 'bitacora.consultar',
        to: '/reportes/bitacora'
      },
      {
        // HU-063: incidencias por tipo, incluidos los intentos de ingreso a exámenes ajenos.
        id: 'admin-incidents-report',
        label: 'Reporte de incidencias',
        icon: FileSearch,
        capability: 'administracion.gestionar',
        to: '/reportes/incidencias'
      }
    ]
  },

  // ---- Docente ----
  {
    id: 'teacher-groups',
    label: 'Grupos académicos y nóminas',
    icon: GraduationCap,
    capability: 'grupos.gestionar',
    items: [
      {
        id: 'teacher-subjects',
        label: 'Materias',
        icon: BookOpen,
        capability: 'grupos.gestionar',
        to: '/materias',
        matches: ['/carreras/:idCarrera/materias/:idMateria/grupos']
      },
      {
        id: 'teacher-my-groups',
        label: 'Mis grupos',
        icon: Users,
        capability: 'grupos.gestionar',
        to: '/mis-cursos',
        matches: ['/cursos/:idGrupo', '/grupos/:idGrupo/*']
      },
      {
        id: 'teacher-upload-roster',
        label: 'Cargar nómina de estudiantes',
        icon: FileUp,
        capability: 'grupos.gestionar',
        to: '/cargar-nomina'
      },
      {
        id: 'teacher-my-assistants',
        label: 'Mis auxiliares',
        icon: UserCheck,
        capability: 'auxiliares.gestionar',
        to: '/mis-auxiliares'
      },
      {
        // HU-070: pedir a la nómina que registre su identidad antes del examen.
        id: 'teacher-identity-requests',
        label: 'Solicitar registro previo',
        icon: MailCheck,
        capability: 'grupos.gestionar',
        to: '/registro-previo'
      }
    ]
  },
  {
    id: 'teacher-exam-prep',
    label: 'Preparación de exámenes',
    icon: NotebookPen,
    capability: 'examenes.gestionar',
    items: [
      {
        id: 'teacher-scheduled-exams',
        label: 'Programados',
        icon: CalendarClock,
        capability: 'examenes.gestionar',
        to: '/examenes/programados',
        matches: ['/examenes/:examId/*']
      },
      {
        id: 'teacher-create-exam',
        label: 'Registrar examen',
        icon: CalendarPlus,
        capability: 'examenes.gestionar',
        to: '/examenes/nuevo'
      },
      {
        id: 'teacher-edit-exam',
        label: 'Editar examen',
        icon: SquarePen,
        capability: 'examenes.gestionar',
        to: '/examenes/editar',
        matches: ['/examenes/:examId/editar']
      },
      {
        id: 'teacher-enable-assistant',
        label: 'Habilitar auxiliar para el examen',
        icon: KeyRound,
        capability: 'auxiliares.examen',
        to: '/examenes/auxiliares',
        matches: ['/examenes/:examId/auxiliares']
      },
      {
        id: 'teacher-invite-collaborators',
        label: 'Invitar docentes colaboradores',
        icon: UserRoundPlus,
        capability: 'docentes.invitar',
        to: '/colaboradores/invitar'
      },
      {
        id: 'teacher-exam-invitations',
        label: 'Invitaciones recibidas',
        icon: MailOpen,
        capability: 'examenes.gestionar',
        to: '/invitaciones',
        badge: 'pendingInvitations'
      },
      {
        id: 'teacher-upload-eligible',
        label: 'Cargar lista de habilitados',
        icon: ListChecks,
        capability: 'examenes.cargar-habilitados',
        to: '/examenes/habilitados'
      },
      {
        id: 'teacher-distribute-eligible',
        label: 'Distribuir habilitados',
        icon: Shuffle,
        capability: 'examenes.distribuir-habilitados',
        to: '/examenes/distribucion'
      }
    ]
  },
  {
    id: 'teacher-entry-and-progress',
    label: 'Control de ingreso y examen en curso',
    icon: DoorOpen,
    capability: 'examenes.gestionar',
    items: [
      {
        id: 'teacher-entry-control',
        label: 'Control de ingreso',
        icon: ScanFace,
        capability: 'ingreso.operar',
        to: '/control-ingreso',
        matches: ['/examenes/:examId/control-ingreso']
      },
      { id: 'teacher-exam-attendance', ...examAttendanceItem },
      {
        id: 'teacher-exam-timer',
        label: 'Controlar tiempo del examen',
        icon: Timer,
        capability: 'examenes.controlar-tiempo',
        to: '/examenes/controlar-tiempo'
      },
      {
        id: 'teacher-exam-in-progress',
        label: 'En curso',
        icon: PlaySquare,
        to: '/examenes/en-curso',
        capability: 'ingreso.operar',
        matches: ['/examenes/:examId/en-curso']
      },
      {
        id: 'teacher-finish-exam',
        label: 'Terminar examen',
        icon: CircleStop,
        capability: 'examenes.gestionar',
        to: '/examenes/terminar'
      },
      {
        id: 'teacher-late-student',
        label: 'Registrar estudiante con retraso',
        icon: ClockAlert,
        to: '/retrasos',
        capability: 'ingreso.operar',
        matches: ['/examenes/:examId/retrasos']
      },
      {
        id: 'teacher-exam-situations',
        label: 'Registrar situación excepcional',
        icon: AlertTriangle,
        capability: 'situaciones.registrar',
        to: '/situacion-excepcional'
      },
      {
        id: 'teacher-exceptional-student',
        label: 'Registrar estudiante excepcional',
        icon: UserStar,
        capability: 'casos-especiales.gestionar',
        to: '/estudiante-excepcional'
      },
      {
        id: 'teacher-report-incident',
        label: 'Reportar incidencia',
        icon: FileWarning,
        capability: 'incidencias.registrar',
        to: '/reportar-incidencia'
      }
    ]
  },
  {
    id: 'teacher-risk-center',
    label: 'Central de riesgo',
    icon: ShieldAlert,
    capability: 'examenes.gestionar',
    items: [
      {
        id: 'teacher-incident-reports',
        label: 'Revisar reportes de incidencias',
        icon: FileSearch,
        capability: 'incidencias.revisar',
        to: '/incidencias',
        badge: 'pendingIncidents'
      },
      {
        id: 'teacher-risk-query',
        label: 'Central de riesgo',
        icon: ScanSearch,
        capability: 'riesgo.consultar',
        to: '/central-riesgo'
      },
      {
        id: 'teacher-rectification-requests',
        label: 'Solicitudes de rectificación',
        icon: FilePenLine,
        capability: 'riesgo.confirmar_rectificacion',
        to: '/solicitudes-rectificacion',
        badge: 'pendingRectifications'
      }
    ]
  },
  {
    id: 'teacher-history',
    label: 'Historial de exámenes y reportes',
    icon: History,
    capability: 'examenes.gestionar',
    items: [
      {
        id: 'teacher-exam-history',
        label: 'Historial de mis exámenes',
        icon: CalendarCheck,
        capability: 'examenes.gestionar',
        to: '/historial'
      },
      {
        id: 'teacher-exam-report',
        label: 'Generar reporte de examen',
        icon: FileText,
        capability: 'examenes.gestionar',
        to: '/examenes/reportes',
        matches: ['/examenes/:examId/reporte-final']
      }
    ]
  },

  // ---- Auxiliar ----
  {
    id: 'assistant-exams',
    label: 'Exámenes y grupos',
    icon: GraduationCap,
    capability: 'ingreso.puerta',
    items: [
      {
        id: 'assistant-my-groups',
        label: 'Mis grupos',
        icon: Users,
        capability: 'asignaciones.consultar'
      },
      {
        id: 'assistant-my-exams',
        label: 'Mis exámenes',
        icon: CalendarClock,
        capability: 'ingreso.operar',
        to: '/mis-examenes'
      }
    ]
  },
  {
    id: 'assistant-entry-and-reports',
    label: 'Control de ingreso y reportes',
    icon: DoorOpen,
    capability: 'ingreso.puerta',
    items: [
      {
        id: 'assistant-entry-control',
        label: 'Control de ingreso',
        icon: ScanFace,
        capability: 'ingreso.operar',
        to: '/control-ingreso',
        matches: ['/examenes/:examId/control-ingreso']
      },
      { id: 'assistant-exam-attendance', ...examAttendanceItem },
      {
        id: 'assistant-exam-situations',
        label: 'Registrar situación excepcional',
        icon: AlertTriangle,
        capability: 'situaciones.registrar',
        to: '/situacion-excepcional'
      },
      {
        id: 'assistant-report-incident',
        label: 'Reportar incidencia',
        icon: FileWarning,
        capability: 'incidencias.registrar',
        to: '/reportar-incidencia'
      },
      {
        id: 'assistant-exam-in-progress',
        label: 'En curso',
        icon: PlaySquare,
        to: '/examenes/en-curso',
        capability: 'ingreso.operar',
        matches: ['/examenes/:examId/en-curso']
      },
      {
        id: 'assistant-late-student',
        label: 'Registrar estudiante con retraso',
        icon: ClockAlert,
        to: '/retrasos',
        capability: 'ingreso.operar',
        matches: ['/examenes/:examId/retrasos']
      }
    ]
  }
]
