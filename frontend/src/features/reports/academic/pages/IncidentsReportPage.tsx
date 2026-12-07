import { useEffect, useState } from 'react'
import { Download, FileSpreadsheet, ShieldCheck } from 'lucide-react'
import { DataPagination } from '@/components/common/DataPagination'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Toast } from '@/components/ui/toast'
import { cn } from '@/lib/utils'
import { IncidentsReportCardList } from '../components/IncidentsReportCardList'
import { IncidentsReportFilters } from '../components/IncidentsReportFilters'
import { IncidentsReportStats } from '../components/IncidentsReportStats'
import { IncidentsReportTable } from '../components/IncidentsReportTable'
import { useIncidentsReport } from '../hooks/useIncidentsReport'
import { useIncidentsReportFilters } from '../hooks/useIncidentsReportFilters'
import { useReportCatalogs } from '../hooks/useReportCatalogs'
import { getIncidentsReportFile } from '../services/incidentsReportService'

export const INCIDENTS_REPORT_PATH = '/reportes/incidencias'

/** Ruta del reporte de intentos a exámenes ajenos, que HU-063 reemplazó: redirige al de incidencias. */
export const LEGACY_ALIEN_ATTEMPTS_PATH = '/reportes/intentos'

const RANGE_ERROR = 'La fecha de inicio debe ser anterior a la fecha de fin.'

type FileFormat = 'pdf' | 'excel'

const EXTENSION: Record<FileFormat, string> = { pdf: 'pdf', excel: 'xlsx' }

/**
 * HU-063 · Reporte de incidencias por facultad. Solo Administrador.
 *
 * Reúne los reportes de falta (con su estado de revisión) y los intentos de ingreso a exámenes ajenos que nadie
 * reportó. Los filtros viven en la URL; la tabla y las tarjetas muestran lo mismo y la paginación es del servidor.
 * El PDF y el Excel siguen el formato estándar: una sección por tipo de incidencia.
 */
export function IncidentsReportPage() {
  const { filters, setRange, setFaculty, setCareer, setType, setState, setPage } = useIncidentsReportFilters()
  const catalogs = useReportCatalogs()
  const { page, isStale, status, error, reload } = useIncidentsReport(filters)

  // Borrador local del rango: solo se aplica al pulsar «Generar».
  const [desdeDraft, setDesdeDraft] = useState(filters.desde)
  const [hastaDraft, setHastaDraft] = useState(filters.hasta)
  const [downloading, setDownloading] = useState<FileFormat | null>(null)
  const [fileError, setFileError] = useState<string | null>(null)

  useEffect(() => {
    setDesdeDraft(filters.desde)
    setHastaDraft(filters.hasta)
  }, [filters.desde, filters.hasta])

  const rangeError = desdeDraft > hastaDraft ? RANGE_ERROR : null

  function handleGenerate() {
    if (rangeError) return
    setRange(desdeDraft, hastaDraft)
  }

  async function handleDownload(format: FileFormat) {
    setDownloading(format)

    try {
      const { desde, hasta, facultad, carrera, tipo, estado } = filters
      const blob = await getIncidentsReportFile(format, { desde, hasta, facultad, carrera, tipo, estado })
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      const range = `${filters.desde.replace(/-/g, '')}-${filters.hasta.replace(/-/g, '')}`
      anchor.download = `reporte-incidencias-${range}.${EXTENSION[format]}`
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()
      URL.revokeObjectURL(url)
    } catch {
      setFileError('Intente de nuevo o revise su conexión.')
    } finally {
      setDownloading(null)
    }
  }

  const settled = page !== null && !isStale && status !== 'error'
  const hasRows = page !== null && page.items.length > 0 && status !== 'error'

  return (
    <AppShell mobileTitle="Reporte de incidencias" breadcrumbs={[{ label: 'Supervisión' }, { label: 'Reportes' }]}>
      <PageHeader
        title="Reporte de incidencias"
        subtitle="Incidencias de los exámenes por tipo, incluidos los intentos de ingreso a exámenes ajenos."
        actions={
          <div className="flex flex-wrap gap-2">
            <Button
              variant="outline"
              onClick={() => void handleDownload('pdf')}
              disabled={!settled || downloading !== null}
            >
              <Download className="size-4" aria-hidden="true" />
              Descargar PDF
            </Button>
            <Button
              variant="outline"
              onClick={() => void handleDownload('excel')}
              disabled={!settled || downloading !== null}
            >
              <FileSpreadsheet className="size-4" aria-hidden="true" />
              Descargar Excel
            </Button>
          </div>
        }
      />

      <div className="space-y-4">
        <IncidentsReportFilters
          desde={desdeDraft}
          hasta={hastaDraft}
          faculty={filters.facultad}
          career={filters.carrera}
          type={filters.tipo}
          state={filters.estado}
          faculties={catalogs.faculties}
          careers={catalogs.careers}
          types={catalogs.types}
          facultiesUnavailable={catalogs.facultiesUnavailable}
          careersUnavailable={catalogs.careersUnavailable}
          typesUnavailable={catalogs.typesUnavailable}
          rangeError={rangeError}
          generating={status === 'loading'}
          onDesdeChange={setDesdeDraft}
          onHastaChange={setHastaDraft}
          onFacultyChange={setFaculty}
          onCareerChange={setCareer}
          onTypeChange={setType}
          onStateChange={setState}
          onGenerate={handleGenerate}
        />

        <IncidentsReportStats stats={page?.stats ?? null} />

        <Card className="overflow-hidden p-0" aria-busy={status === 'loading' || isStale}>
          {page === null && status === 'loading' && <LoadingState rows={6} label="Cargando reporte" />}

          {status === 'error' && error && <ErrorState error={error} onRetry={reload} />}

          {settled && page.items.length === 0 && (
            <EmptyState
              icon={ShieldCheck}
              title="Sin incidencias en este rango"
              description="No hubo incidencias ni intentos de ingreso a exámenes ajenos con estos filtros."
            />
          )}

          {hasRows && (
            <div className={cn(isStale && 'opacity-60 transition-opacity')}>
              <div className="hidden md:block">
                <IncidentsReportTable records={page.items} />
              </div>

              <IncidentsReportCardList records={page.items} />

              <DataPagination
                page={page.page}
                perPage={page.perPage}
                total={page.total}
                totalPages={page.totalPages}
                onPageChange={(next) => setPage(next)}
                itemLabel="incidencias"
                summaryPrefix=""
                disabled={isStale}
              />
            </div>
          )}
        </Card>
      </div>

      {fileError !== null && (
        <Toast
          title="No se pudo descargar el archivo"
          description={fileError}
          variant="error"
          duration={6000}
          onClose={() => setFileError(null)}
        />
      )}
    </AppShell>
  )
}
