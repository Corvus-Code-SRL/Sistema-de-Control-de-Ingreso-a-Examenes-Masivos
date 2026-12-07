import { useCallback, useState } from 'react'
import { Clock3, UserPlus } from 'lucide-react'
import { ErrorState } from '@/components/common/ErrorState'
import { Button } from '@/components/ui/button'
import { Toast } from '@/components/ui/toast'
import { useTemporaryAssistantAction } from '../hooks/useTemporaryAssistantAction'
import { useTemporaryAssistants } from '../hooks/useTemporaryAssistants'
import {
  CREATE_TEMPORARY_LABEL,
  CREATED_TITLE,
  DEACTIVATED_NOTICE,
  EMPTY_LIST_NOTICE,
  READ_ONLY_NOTICE,
  REGENERATED_TITLE,
  TEMPORARY_SECTION_HINT,
  TEMPORARY_SECTION_TITLE,
} from '../lib/temporaryAssistantTexts'
import type { GeneratedCredentials } from '../types/temporaryAssistant.types'
import { ConfirmTemporaryActionDialog } from './ConfirmTemporaryActionDialog'
import { CreateTemporaryAssistantDialog } from './CreateTemporaryAssistantDialog'
import { GeneratedCredentialsDialog } from './GeneratedCredentialsDialog'
import { TemporaryAssistantRow } from './TemporaryAssistantRow'
import { Alert } from '@/components/ui/alert'

interface TemporaryAssistantsSectionProps {
  examId: number
}

interface Credentials {
  data: GeneratedCredentials
  title: string
}

/**
 * Sección «Auxiliares temporales» del examen (HU-067): el docente dueño crea cuentas de un solo día para quien le
 * ayuda en la puerta, sin código SIS, y las regenera o desactiva. Con el examen terminado queda de solo lectura.
 */
export function TemporaryAssistantsSection({ examId }: TemporaryAssistantsSectionProps) {
  const list = useTemporaryAssistants(examId)
  const [creating, setCreating] = useState(false)
  const [credentials, setCredentials] = useState<Credentials | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const dismissNotice = useCallback(() => setNotice(null), [])
  const closeCredentials = useCallback(() => setCredentials(null), [])

  const { refresh } = list
  const showCreated = useCallback(
    (created: GeneratedCredentials) => {
      setCredentials({ data: created, title: CREATED_TITLE })
      void refresh()
    },
    [refresh]
  )
  const action = useTemporaryAssistantAction({
    examId,
    onRegenerated: (regenerated) => setCredentials({ data: regenerated, title: REGENERATED_TITLE }),
    onDone: async (kind) => {
      await refresh()
      if (kind === 'deactivate') setNotice(DEACTIVATED_NOTICE)
    },
  })

  const data = list.data

  return (
    <section
      aria-labelledby="auxiliares-temporales-titulo"
      className="rounded-xl border border-border-soft bg-surface p-5"
    >
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-center gap-2">
          <Clock3 className="size-5" aria-hidden="true" />
          <div>
            <h2 id="auxiliares-temporales-titulo" className="sciem-h3">
              {TEMPORARY_SECTION_TITLE}
            </h2>
            <p className="text-sm text-muted-foreground">{TEMPORARY_SECTION_HINT}</p>
          </div>
        </div>

        {data?.editable && (
          <Button type="button" size="sm" onClick={() => setCreating(true)}>
            <UserPlus aria-hidden="true" />
            {CREATE_TEMPORARY_LABEL}
          </Button>
        )}
      </div>

      {notice && (
        <Toast title={notice} description="La lista de auxiliares temporales se actualizó." onClose={dismissNotice} />
      )}

      {list.status === 'loading' && data === null && (
        <p className="text-sm text-muted-foreground">Cargando auxiliares temporales...</p>
      )}

      {list.status === 'error' && list.error && data === null && (
        <ErrorState error={list.error} onRetry={list.retry} className="py-6" />
      )}

      {data && (
        <>
          {!data.editable && (
            <Alert variant="neutral" role="status" className="mb-3">
              {READ_ONLY_NOTICE}
            </Alert>
          )}

          {data.auxiliares.length === 0 ? (
            <p className="text-sm text-muted-foreground">{EMPTY_LIST_NOTICE}</p>
          ) : (
            <ul>
              {data.auxiliares.map((assistant) => (
                <TemporaryAssistantRow
                  key={assistant.id_usuario}
                  assistant={assistant}
                  editable={data.editable}
                  busy={action.busy}
                  onAction={action.ask}
                />
              ))}
            </ul>
          )}

          <CreateTemporaryAssistantDialog
            open={creating}
            examId={examId}
            classrooms={data.ambientes}
            onOpenChange={setCreating}
            onCreated={showCreated}
          />
        </>
      )}

      <ConfirmTemporaryActionDialog
        pending={action.pending}
        busy={action.busy}
        error={action.error}
        onConfirm={() => void action.confirm()}
        onCancel={action.dismiss}
      />

      <GeneratedCredentialsDialog
        credentials={credentials?.data ?? null}
        title={credentials?.title ?? ''}
        shareContext={{
          examName: data?.nombre_examen ?? null,
          classroomName:
            data?.ambientes.find((room) => room.id_ambiente === credentials?.data.id_ambiente)?.nro_aula ?? null,
        }}
        onClose={closeCredentials}
      />
    </section>
  )
}
