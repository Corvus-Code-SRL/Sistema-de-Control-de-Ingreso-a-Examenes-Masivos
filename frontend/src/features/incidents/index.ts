// API pública del feature incidents
export { IncidentsPage } from './pages/IncidentsPage'
export { ReportIncidentPage } from './pages/ReportIncidentPage'
export { ReportIncidentDialog } from './components/ReportIncidentDialog'
export { REPORT_INCIDENT_FLOW } from './types/incident.types'
export type { ReportIncidentContext, ReportIncidentFlow } from './types/incident.types'
export { REPORT_INCIDENT_MESSAGES } from './components/reportIncidentMessages'
export { usePendingIncidentsCount } from './hooks/usePendingIncidentsCount'
//De HU-057 Situacion Excepcional
export { ExamSituationDialog } from './components/ExamSituationDialog'
export { ExamSituationsPanel } from './components/ExamSituationsPanel'
export type { ExamSituationContext, SituationCreated } from './types/exam-situation.types'
export { ExamSituationsPage } from './pages/ExamSituationsPage'
