export {
  IncidentsReportPage,
  INCIDENTS_REPORT_PATH,
  LEGACY_ALIEN_ATTEMPTS_PATH,
} from './pages/IncidentsReportPage'
export {
  getIncidentsReport,
  getIncidentsReportFile,
  INCIDENTS_REPORT_PER_PAGE,
} from './services/incidentsReportService'
export { getFaculties } from './services/facultiesService'
export { getCareers, getFaultTypes } from './services/reportCatalogService'
export type {
  Career,
  Faculty,
  FaultType,
  IncidentRecord,
  IncidentState,
  IncidentsReportFilters,
  IncidentsReportListResponse,
  IncidentsReportPage as IncidentsReportPageData,
  IncidentsReportStats,
  IncidentTypeFilter,
} from './types/incidentsReport.types'
