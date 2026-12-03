import { useCallback, useEffect, useId, useState } from 'react'
import { Send, Users } from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { EmptyState } from '@/components/common/EmptyState'
import { ErrorState } from '@/components/common/ErrorState'
import { FormSelect } from '@/components/common/FormSelect'
import { LoadingState } from '@/components/common/LoadingState'
import { PageHeader } from '@/components/common/PageHeader'
import { AppShell } from '@/components/layout/AppShell'
import { usePolling } from '@/hooks/usePolling'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Toast } from '@/components/ui/toast'
import { ApiError } from '@/lib/api-client'
import { cn } from '@/lib/utils'
import { ConfirmSendDialog } from '../components/ConfirmSendDialog'
import { StudentLinksTable } from '../components/StudentLinksTable'
import { FILTER_ORDER, filterStudents, STATE_LABELS } from '../lib/linkStates'
import { getRosterLinkSummary, listRequestGroups, requestRosterLinks } from '../services/identityLinkRequestService'
import type { GroupOption, RosterLinkSummary, StateFilter } from '../types/identityLinkRequest.types'
import { Label } from '@/components/ui/label'

export const IDENTITY_LINK_REQUESTS_PATH = '/registro-previo'

const TITLE = 'Solicitar registro previo'

/** Mientras haya correos en cola, el resumen se vuelve a pedir cada tanto para ver «Enviado» o «Error». */
export const POLL_INTERVAL_MS = 20_000

function groupIdFrom(raw: string | null): number | null {
  if (raw === null || !/^[0-9]{1,9}$/.test(raw)) return null
  const id = Number(raw)

  return id > 0 ? id : null
}

function toApiError(error: unknown): ApiError {
  return error instanceof ApiError ? error : new ApiError(0, 'No se pudo conectar con el servidor.')
}

/**
 * HU-070 · Solicitar registro previo. Vista propia: se entra desde el menú y el grupo se elige aquí.
 * Confirmar solo deja los enlaces en cola; los correos los envía el servidor por lotes.
 */
export function IdentityLinkRequestsPage() {
  const [params, setParams] = useSearchParams()
  const groupId = groupIdFrom(params.get('grupo'))
  const selectId = useId()

  const [groups, setGroups] = useState<GroupOption[] | null>(null)
  const [groupsError, setGroupsError] = useState<ApiError | null>(null)
  const [loadedSummary, setSummary] = useState<RosterLinkSummary | null>(null)
  // Solo vale el resumen del grupo elegido: sin grupo no queda nada que enviar, y una respuesta atrasada
  // de otro grupo no lo vuelve a mostrar.
  const summary = loadedSummary?.id_grupo === groupId ? loadedSummary : null
  const [summaryError, setSummaryError] = useState<ApiError | null>(null)
  const [filter, setFilter] = useState<StateFilter>('TODOS')
  const [confirming, setConfirming] = useState(false)
  const [sending, setSending] = useState(false)
  const [toast, setToast] = useState<{ title: string; description: string; variant: 'success' | 'error' } | null>(null)

  const loadGroups = useCallback(() => {
    setGroupsError(null)
    listRequestGroups()
      .then((list) => {
        setGroups(list)
        // Un solo grupo: se elige solo, sin dejar una entrada extra en el historial.
        if (list.length === 1) {
          setParams(
            (current) => (current.get('grupo') === null ? new URLSearchParams({ grupo: String(list[0].id_grupo) }) : current),
            { replace: true }
          )
        }
      })
      .catch((error: unknown) => setGroupsError(toApiError(error)))
  }, [setParams])

  useEffect(() => {
    loadGroups()
  }, [loadGroups])

  const loadSummary = useCallback((id: number, quiet = false) => {
    if (!quiet) {
      setSummary(null)
      setSummaryError(null)
    }

    getRosterLinkSummary(id)
      .then(setSummary)
      .catch((error: unknown) => {
        if (!quiet) setSummaryError(toApiError(error))
      })
  }, [])

  const closeToast = useCallback(() => setToast(null), [])

  useEffect(() => {
    setFilter('TODOS')
    setConfirming(false)
    if (groupId === null) setSummary(null)
    else loadSummary(groupId)
  }, [groupId, loadSummary])

  const queued = summary?.totales.EN_COLA ?? 0

  // Mientras haya enlaces en cola se refresca en silencio: un fallo pasajero no reemplaza lo que ya se ve.
  usePolling(async (signal) => {
    if (groupId === null) return
    try {
      const next = await getRosterLinkSummary(groupId)
      if (!signal.aborted) setSummary(next)
    } catch {
      // Silencioso, igual que antes: el siguiente turno vuelve a intentar.
    }
  }, {
    intervalMs: POLL_INTERVAL_MS,
    enabled: groupId !== null && queued > 0,
    immediate: false,
    initialDelayMs: POLL_INTERVAL_MS,
    resetKey: groupId,
  })

  const groupLabel = groups?.find((group) => group.id_grupo === groupId)?.label ?? 'Grupo seleccionado'
  const toSend = summary ? summary.totales.a_enviar + summary.totales.a_reintentar : 0

  async function confirmSend() {
    if (groupId === null) return
    setSending(true)

    try {
      const result = await requestRosterLinks(groupId)
      const count = result.encolados + result.reintentos
      setToast({
        title: count === 1 ? '1 enlace en cola' : `${count} enlaces en cola`,
        description: 'Los correos salen por lotes; el estado se actualiza en esta vista.',
        variant: 'success',
      })
      setConfirming(false)
      loadSummary(groupId, true)
    } catch (error: unknown) {
      const apiError = toApiError(error)
      setConfirming(false)
      setToast({ title: 'No se enviaron los enlaces', description: apiError.message, variant: 'error' })
      loadSummary(groupId, true)
    } finally {
      setSending(false)
    }
  }

  return (
    <AppShell
      mobileTitle={TITLE}
      breadcrumbs={[{ label: 'Grupos académicos y nóminas' }, { label: TITLE }]}
      period={summary?.periodo ?? undefined}
    >
      <PageHeader
        title={TITLE}
        subtitle="Envíe el enlace de registro de identidad a los estudiantes de su nómina. Quien ya se registró o tiene un enlace vigente no recibe otro."
      />

      <Card className="p-4">
        {groups === null && !groupsError ? <LoadingState rows={1} label="Cargando sus grupos" /> : null}
        {groupsError && groupId === null ? <ErrorState error={groupsError} onRetry={loadGroups} /> : null}
        {groups !== null && groups.length === 0 && groupId === null ? (
          <EmptyState
            icon={Users}
            title="No tiene grupos activos"
            description="El registro previo se pide para un grupo activo que usted dicta en el período vigente."
          />
        ) : null}
        {groups !== null && (groups.length > 0 || groupId !== null) ? (
          <div className="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
            <div className="space-y-1.5">
              <Label htmlFor={selectId} className="text-foreground">
                Grupo-materia
              </Label>
              <FormSelect
                id={selectId}
                placeholder="Seleccione un grupo"
                emptyOptionLabel="Seleccione un grupo"
                value={groupId === null ? undefined : String(groupId)}
                onValueChange={(value) => {
                  const id = groupIdFrom(value)
                  setParams(id === null ? {} : { grupo: String(id) })
                }}
                options={[
                  ...(groupId !== null && !groups.some((group) => group.id_grupo === groupId)
                    ? [{ value: String(groupId), label: 'Grupo seleccionado' }]
                    : []),
                  ...groups.map((group) => ({ value: String(group.id_grupo), label: group.label })),
                ]}
              />
            </div>
            <div className="text-sm">
              <p className="text-muted-foreground">Vigencia del enlace</p>
              <p className="font-semibold text-foreground">{summary?.vigencia_dias ?? 7} días desde el envío</p>
              <p className="text-xs text-muted-foreground">Regla fija del sistema</p>
            </div>
          </div>
        ) : null}
      </Card>

      {groupId !== null && summaryError ? (
        <Card className="p-0">
          <ErrorState error={summaryError} onRetry={() => loadSummary(groupId)} />
        </Card>
      ) : null}

      {groupId !== null && !summary && !summaryError ? (
        <Card className="p-0">
          <LoadingState rows={3} label="Cargando la nómina" />
        </Card>
      ) : null}

      {summary ? (
        <>
          <section aria-label="Resumen de la nómina" className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            {(
              [
                ['En la nómina', summary.totales.nomina],
                ['Registrados', summary.totales.REGISTRADO],
                ['Con enlace vigente', summary.totales.ENLACE_VIGENTE],
                ['En cola de envío', summary.totales.EN_COLA],
                ['Pendientes', summary.totales.PENDIENTE],
                ['Error o revisión', summary.totales.ERROR_ENVIO + summary.totales.REQUIERE_REVISION],
              ] as Array<[string, number]>
            ).map(([label, value]) => (
              <Card key={label} className="p-3">
                <p className="text-2xl font-semibold text-foreground">{value}</p>
                <p className="text-xs text-muted-foreground">{label}</p>
              </Card>
            ))}
          </section>

          <Card className="p-0">
            <div className="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
              <div role="group" aria-label="Filtrar por estado" className="flex flex-wrap gap-2">
                {FILTER_ORDER.map((option) => {
                  const count = option === 'TODOS' ? summary.totales.nomina : summary.totales[option]
                  if (option !== 'TODOS' && count === 0) return null

                  return (
                    <Button
                      key={option}
                      type="button"
                      size="sm"
                      variant={filter === option ? 'default' : 'outline'}
                      aria-pressed={filter === option}
                      onClick={() => setFilter(option)}
                    >
                      {option === 'TODOS' ? 'Todos' : STATE_LABELS[option]} {count}
                    </Button>
                  )
                })}
              </div>
              <Button type="button" disabled={toSend === 0} onClick={() => setConfirming(true)}>
                <Send data-icon="inline-start" />
                {`Enviar enlaces (${toSend})`}
              </Button>
            </div>

            <StudentLinksTable students={filterStudents(summary.estudiantes, filter)} />

            <p className={cn('border-t border-border px-4 py-2 text-xs text-muted-foreground')}>
              {summary.totales.nomina} estudiantes · sin CI ni fotografías
            </p>
          </Card>

          <ConfirmSendDialog
            open={confirming}
            groupLabel={groupLabel}
            validityDays={summary.vigencia_dias}
            totals={summary.totales}
            sending={sending}
            onConfirm={() => {
              void confirmSend()
            }}
            onCancel={() => setConfirming(false)}
          />
        </>
      ) : null}

      {toast ? (
        <Toast title={toast.title} description={toast.description} variant={toast.variant} onClose={closeToast} />
      ) : null}
    </AppShell>
  )
}
