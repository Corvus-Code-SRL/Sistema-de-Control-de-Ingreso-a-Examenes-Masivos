import { useCallback, useEffect, useState } from 'react'
import { Search, Users } from 'lucide-react'
import { Toast } from '@/components/ui/toast'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAsyncResource } from '@/hooks/useAsyncResource'
import { ApiError } from '@/lib/api-client'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { useExamAssistants } from '../hooks/useExamAssistants'
import { assistantsService } from '../services/assistantsService'
import type { Assistant } from '../types/assistant.types'
import { EnabledAssistantsSection } from './EnabledAssistantsSection'
import { TemporaryAssistantsSection } from './TemporaryAssistantsSection'

type Candidate = Pick<Assistant, 'id_usuario' | 'nombre_completo' | 'cod_sis'>

function errorMessage(error: unknown): string {
  if (error instanceof ApiError && error.isValidation) {
    const detail = Object.values(error.errors).flat()[0]
    if (detail) return detail
  }

  return error instanceof Error ? error.message : 'No se pudo completar la operación.'
}

interface ExamAssistantsContentProps {
  examId: number
}

/**
 * Contenido de «Auxiliares del examen»: sugeridos, búsqueda, habilitados con su ambiente y temporales.
 * Un único listado (`useExamAssistants`) alimenta la lista de habilitados, la asignación de ambiente y el
 * estado editable de toda la página.
 */
export function ExamAssistantsContent({ examId }: ExamAssistantsContentProps) {
  const exam = useExamAssistants(examId)
  const suggested = useAsyncResource((signal) => assistantsService.suggestedForExam(examId, signal), [examId])
  const data = exam.data
  const suggestions = suggested.data ?? []

  const [searchResults, setSearchResults] = useState<Assistant[]>([])
  const [query, setQuery] = useState('')
  const [searching, setSearching] = useState(false)
  const [busyId, setBusyId] = useState<string | null>(null)
  const [searchError, setSearchError] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const dismissNotice = useCallback(() => setNotice(null), [])
  const [removeTarget, setRemoveTarget] = useState<Candidate | null>(null)

  const { reload: reloadExam } = exam
  const { reload: reloadSuggested } = suggested
  const reloadAll = useCallback(() => {
    reloadExam()
    reloadSuggested()
  }, [reloadExam, reloadSuggested])

  const loading = data === null && exam.status === 'loading'
  const loadError = data === null || suggested.data === null ? (exam.error ?? suggested.error) : null

  useEffect(() => {
    const criteria = query.trim()
    setSearchResults([])

    if (criteria.length < 2 || !data?.editable) {
      setSearchError(null)
      setSearching(false)
      return
    }

    const controller = new AbortController()
    setSearching(true)
    setSearchError(null)

    const timer = setTimeout(() => {
      void assistantsService
        .search(criteria, controller.signal)
        .then((results) => {
          if (!controller.signal.aborted) setSearchResults(results)
        })
        .catch((error: unknown) => {
          if (!controller.signal.aborted) setSearchError(errorMessage(error))
        })
        .finally(() => {
          if (!controller.signal.aborted) setSearching(false)
        })
    }, 300)

    return () => {
      clearTimeout(timer)
      controller.abort()
    }
  }, [query, data?.editable])

  const enabledIds = new Set(data?.auxiliares.map((assistant) => assistant.id_usuario) ?? [])

  async function enable(userId: string) {
    if (!data?.editable || busyId !== null) return

    setBusyId(userId)
    setActionError(null)
    setNotice(null)

    try {
      await assistantsService.enableForExam(examId, userId)
      reloadAll()
      setNotice('Auxiliar habilitado correctamente.')
    } catch (error: unknown) {
      setActionError(errorMessage(error))
    } finally {
      setBusyId(null)
    }
  }

  async function remove() {
    if (!data?.editable || !removeTarget || busyId !== null) return

    const userId = removeTarget.id_usuario
    setBusyId(userId)
    setActionError(null)
    setNotice(null)

    try {
      await assistantsService.removeFromExam(examId, userId)
      reloadAll()
      setRemoveTarget(null)
      setNotice('Auxiliar quitado correctamente.')
    } catch (error: unknown) {
      setActionError(errorMessage(error))
    } finally {
      setBusyId(null)
    }
  }

  function candidateRow(person: Candidate) {
    const enabled = enabledIds.has(person.id_usuario)

    return (
      <div
        key={person.id_usuario}
        className="flex flex-wrap items-center justify-between gap-3 border-b border-border-soft py-3 last:border-0"
      >
        <div className="min-w-0">
          <p className="font-medium text-foreground">{person.nombre_completo}</p>
          <p className="text-sm text-muted-foreground">SIS: {person.cod_sis}</p>
        </div>

        {data?.editable && (
          <Button
            type="button"
            size="sm"
            variant={enabled ? 'outline' : 'default'}
            disabled={enabled || busyId !== null}
            onClick={() => void enable(person.id_usuario)}
          >
            {enabled ? 'Habilitado' : busyId === person.id_usuario ? 'Habilitando...' : 'Habilitar'}
          </Button>
        )}
      </div>
    )
  }

  return (
    <>
      {loading && <p className="text-sm text-muted-foreground">Cargando auxiliares...</p>}

      {loadError && (
        <div role="alert" className="space-y-3">
          <p className="text-sm text-danger">{errorMessage(loadError)}</p>
          <Button variant="outline" onClick={reloadAll}>
            Reintentar
          </Button>
        </div>
      )}

      {data && !loadError && (
        <div className="mx-auto max-w-5xl space-y-6">
          {!data.editable && (
            <div role="status" className="rounded-xl border border-border-soft bg-surface p-4 text-sm">
              El control de ingreso ya empezó o el examen no permite modificaciones. Esta vista es de solo lectura.
            </div>
          )}

          {actionError && (
            <p role="alert" className="text-sm text-danger">
              {actionError}
            </p>
          )}

          {notice && (
            <Toast
              title={notice}
              description="La lista de auxiliares del examen se actualizó."
              onClose={dismissNotice}
            />
          )}

          {exam.notice && (
            <Toast title={exam.notice.title} description={exam.notice.description} onClose={exam.dismissNotice} />
          )}

          <section className="rounded-xl border border-border-soft bg-surface p-5">
            <div className="mb-4 flex items-center gap-2">
              <Users className="size-5" aria-hidden="true" />
              <div>
                <h2 className="sciem-h3">Auxiliares sugeridos</h2>
                <p className="text-sm text-muted-foreground">Personas vinculadas a los grupos de este examen.</p>
              </div>
            </div>

            {suggestions.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                No hay auxiliares sugeridos. Puede buscar otros auxiliares registrados en el sistema.
              </p>
            ) : (
              suggestions.map(candidateRow)
            )}
          </section>

          {data.editable && (
            <section className="rounded-xl border border-border-soft bg-surface p-5">
              <div className="mb-4 flex items-center gap-2">
                <Search className="size-5" aria-hidden="true" />
                <div>
                  <h2 className="sciem-h3">Buscar otros auxiliares</h2>
                  <p className="text-sm text-muted-foreground">
                    Busque por nombre o código SIS, aunque no pertenezcan a los grupos del examen.
                  </p>
                </div>
              </div>

              <Input
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="Nombre o código SIS"
                aria-label="Buscar auxiliar por nombre o código SIS"
              />

              {searching && <p className="mt-3 text-sm text-muted-foreground">Buscando...</p>}

              {searchError && (
                <p role="alert" className="mt-3 text-sm text-danger">
                  {searchError}
                </p>
              )}

              {!searching && query.trim().length >= 2 && searchResults.length === 0 && !searchError && (
                <p className="mt-3 text-sm text-muted-foreground">No se encontraron auxiliares.</p>
              )}

              <div className="mt-3">{searchResults.map(candidateRow)}</div>
            </section>
          )}

          <EnabledAssistantsSection
            data={data}
            savingUserId={exam.savingUserId}
            busy={busyId !== null}
            assignError={exam.assignError}
            lockedMessage={exam.lockedMessage}
            onAssign={(assistant, classroomId) => void exam.assign(assistant, classroomId)}
            onRemove={setRemoveTarget}
          />

          <TemporaryAssistantsSection examId={examId} />
        </div>
      )}

      <Dialog
        open={removeTarget !== null}
        onOpenChange={(open) => {
          if (!open && busyId === null) setRemoveTarget(null)
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Quitar auxiliar del examen</DialogTitle>
            <DialogDescription>
              ¿Desea quitar a {removeTarget?.nombre_completo}? Esta acción no elimina su cuenta ni sus grupos
              académicos.
            </DialogDescription>
          </DialogHeader>

          {actionError && (
            <p role="alert" className="text-sm text-danger">
              {actionError}
            </p>
          )}

          <DialogFooter>
            <Button variant="outline" disabled={busyId !== null} onClick={() => setRemoveTarget(null)}>
              Cancelar
            </Button>
            <Button variant="destructive" disabled={busyId !== null} onClick={() => void remove()}>
              {busyId !== null ? 'Quitando...' : 'Sí, quitar'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}
