import { useCallback, useMemo, useState } from 'react'
import { AlertTriangle, Inbox } from 'lucide-react'
import { AppShell } from '@/components/layout/AppShell'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { Card } from '@/components/ui/card'
import { Toast } from '@/components/ui/toast'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { IncidentsList } from '../components/IncidentsList'
import { IncidentDetailPanel } from '../components/IncidentDetailPanel'
import { listIncidents } from '../services/incidentsService'
import type { IncidentFilter, IncidentReview } from '../types/incident.types'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'

interface TabDefinition {
  value: IncidentFilter
  label: string
}

const TABS: TabDefinition[] = [
  { value: 'pendiente', label: 'Pendientes' },
  { value: 'revisada', label: 'Revisadas' },
]

type Orden = 'asc' | 'desc'

interface ToastState {
  title: string
  description: string
}

/**
 * Organiza la revisión de incidencias pendientes y revisadas, con lista y detalle adaptables.
 */
export function IncidentsPage() {
  const [filter, setFilter] = useState<IncidentFilter>('pendiente')
  const [orden, setOrden] = useState<Orden>('asc')
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [toast, setToast] = useState<ToastState | null>(null)

  const resource = useAsyncResource(
    useCallback((signal) => listIncidents(filter, undefined, orden, signal), [filter, orden]),
    [filter, orden]
  )

  const incidents = resource.data?.data ?? []
  const totalPendientes = resource.data?.meta?.total_pendientes ?? 0
  const totalRevisadas = resource.data?.meta?.total_revisadas ?? 0

  function handleFilterChange(next: IncidentFilter) {
    setFilter(next)
    setSelectedId(null)
    setOrden(next === 'pendiente' ? 'asc' : 'desc')
  }

  function handleReviewed(message: ToastState) {
    setSelectedId(null)
    setToast(message)
    resource.reload()
  }

  const selectedIncident = useMemo<IncidentReview | null>(
    () => incidents.find((i) => i.id === selectedId) ?? null,
    [incidents, selectedId]
  )

  const isEmpty = resource.status === 'success' && incidents.length === 0
  const isPendiente = filter === 'pendiente'

  return (
    <AppShell
      mobileTitle="Incidencias"
      breadcrumbs={[{ label: 'Exámenes' }, { label: 'Incidencias' }]}
    >
      <PageHeader
        title="Incidencias"
        subtitle="Reportes de sus exámenes que esperan su revisión. Solo lo aprobado llega a la Central de Riesgo."
        actions={
          totalPendientes > 0 && (
            <Badge variant="warning">
              <AlertTriangle aria-hidden="true" />
              {totalPendientes} {totalPendientes === 1 ? 'pendiente' : 'pendientes'}
            </Badge>
          )
        }
      />

      <Tabs value={filter} onValueChange={(value) => handleFilterChange(value as IncidentFilter)} className="gap-5">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <IncidentTabList
            filter={filter}
            totalPendientes={totalPendientes}
            totalRevisadas={totalRevisadas}
          />

          <div className="flex items-center gap-2">
            <Label htmlFor="orden" className="font-normal text-muted-foreground">
              Ordenar por
            </Label>
            <Select value={orden} onValueChange={(value) => setOrden(value as Orden)}>
              <SelectTrigger id="orden" className="w-full sm:w-52">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="asc">Más antiguas primero</SelectItem>
                <SelectItem value="desc">Más recientes primero</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>

        {/* Un panel por pestaña, para que cada `aria-controls` apunte a algo; solo el activo se dibuja. */}
        {TABS.map((tab) => (
          <TabsContent key={tab.value} value={tab.value} className="space-y-5 text-[length:inherit]">
            {resource.status === 'loading' && (
              <Card className="p-0">
                <LoadingState rows={4} label="Cargando incidencias" />
              </Card>
            )}

            {resource.status === 'error' && resource.error && (
              <Card className="p-0">
                <ErrorState error={resource.error} onRetry={resource.reload} />
              </Card>
            )}

            {isEmpty && (
              <Card className="p-0">
                <EmptyState
                  icon={isPendiente ? AlertTriangle : Inbox}
                  title={
                    isPendiente
                      ? 'No hay incidencias pendientes de revisión'
                      : 'No hay incidencias revisadas'
                  }
                  description={
                    isPendiente
                      ? 'Cuando un controlador reporte un intento en uno de sus exámenes, aparecerá aquí.'
                      : 'Las incidencias aprobadas o rechazadas aparecerán aquí.'
                  }
                />
              </Card>
            )}

            {!isEmpty && resource.status === 'success' && (
              <>
                {/* Móvil: el detalle reemplaza la lista */}
                <div className="lg:hidden">
                  {selectedIncident ? (
                    <IncidentDetailPanel
                      incidentId={selectedIncident.id}
                      onReviewed={handleReviewed}
                      onBack={() => setSelectedId(null)}
                    />
                  ) : (
                    <IncidentsList
                      incidents={incidents}
                      selectedId={selectedId}
                      onSelect={setSelectedId}
                      filter={filter}
                    />
                  )}
                </div>

                {/* Escritorio: lista + detalle */}
                <div className="hidden gap-5 lg:grid lg:grid-cols-[420px_1fr]">
                  <IncidentsList
                    incidents={incidents}
                    selectedId={selectedId}
                    onSelect={setSelectedId}
                    filter={filter}
                  />

                  {selectedIncident ? (
                    <IncidentDetailPanel
                      incidentId={selectedIncident.id}
                      onReviewed={handleReviewed}
                    />
                  ) : (
                    <Card className="flex w-full items-center justify-center p-12">
                      <p className="text-sm text-muted-foreground">
                        Seleccione una incidencia para ver el detalle.
                      </p>
                    </Card>
                  )}
                </div>
              </>
            )}
          </TabsContent>
        ))}
      </Tabs>

      {toast && (
        <Toast
          title={toast.title}
          description={toast.description}
          onClose={() => setToast(null)}
        />
      )}
    </AppShell>
  )
}

/* ========================================================================= */

interface TabListProps {
  filter: IncidentFilter
  totalPendientes: number
  totalRevisadas: number
}

function IncidentTabList({ filter, totalPendientes, totalRevisadas }: TabListProps) {
  return (
    // La fila comparte ancho con «Ordenar por»: la línea de las pestañas no ocupa la fila entera.
    <TabsList variant="line" className="w-auto">
      {TABS.map((tab) => {
        const isActive = tab.value === filter
        const count = tab.value === 'pendiente' ? totalPendientes : totalRevisadas

        return (
          <TabsTrigger key={tab.value} value={tab.value}>
            {tab.label}
            {count > 0 && (
              <span
                className={`rounded-full px-1.5 text-xs font-semibold ${
                  isActive ? 'bg-brand-soft text-brand-deep' : 'bg-neutral-soft text-neutral-fg'
                }`}
              >
                {count}
              </span>
            )}
          </TabsTrigger>
        )
      })}
    </TabsList>
  )
}
