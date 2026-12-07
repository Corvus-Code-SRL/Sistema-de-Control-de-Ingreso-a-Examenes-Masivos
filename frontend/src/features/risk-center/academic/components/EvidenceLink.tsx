import { FileX, Paperclip } from 'lucide-react'
import { useEvidenceDownload, type EvidenceFetcher } from '../hooks/useEvidenceDownload'
import type { EvidenceInfo } from '../types/riskRectification.types'
import { formatFileSize } from '../utils/format'

interface EvidenceLinkProps {
  /** Id que entiende `fetcher`: el de la solicitud, o el del registro con el `fetcher` por defecto. */
  id: number
  evidence: EvidenceInfo
  /** Por defecto, la evidencia de un registro de la Central de Riesgo. */
  fetcher?: EvidenceFetcher
  /**
   * Texto del enlace, con el nombre del archivo debajo. Sin `label`, el enlace es el nombre del archivo y debajo
   * dice «Evidencia» (detalle de un registro y tarjeta de rectificación).
   */
  label?: string
}

/** Archivo descargable con la sesión; si ya no está en el servidor lo dice en lugar de ofrecer la descarga. */
export function EvidenceLink({ id, evidence, fetcher, label }: EvidenceLinkProps) {
  const { open, status, message } = useEvidenceDownload(id, evidence.nombre_archivo, fetcher)
  const size = evidence.tamano_bytes !== null ? ` · ${formatFileSize(evidence.tamano_bytes)}` : ''

  if (!evidence.disponible) {
    return (
      <p className="flex items-start gap-2 text-sm text-muted-foreground">
        <FileX className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        {label === undefined ? (
          <span>
            {evidence.nombre_archivo}
            <span className="block text-xs">El archivo de la evidencia no está disponible.</span>
          </span>
        ) : (
          <span>El archivo «{evidence.nombre_archivo}» no está disponible.</span>
        )}
      </p>
    )
  }

  return (
    <div className="space-y-1">
      <button
        type="button"
        onClick={open}
        disabled={status === 'loading'}
        className="flex items-center gap-2 text-left text-sm font-medium text-brand-deep underline-offset-4 hover:underline focus-visible:underline disabled:opacity-60"
      >
        <Paperclip className="size-4 shrink-0" aria-hidden="true" />
        <span className="break-all">{label ?? evidence.nombre_archivo}</span>
      </button>
      <p className="text-xs text-muted-foreground">
        {label === undefined ? 'Evidencia' : evidence.nombre_archivo}
        {size}
        {status === 'loading' && ' · Abriendo…'}
      </p>
      {status === 'error' && message && (
        <p role="alert" className="text-xs text-danger-fg">
          {message}
        </p>
      )}
    </div>
  )
}
