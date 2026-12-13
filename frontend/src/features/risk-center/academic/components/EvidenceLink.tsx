import { FileImage, FileText, FileX, Paperclip } from 'lucide-react'
import { LazyThumbnail } from '@/components/common/LazyThumbnail'
import { useEvidenceDownload, type EvidenceFetcher } from '../hooks/useEvidenceDownload'
import { getRiskCenterEvidence } from '../services/riskCenterService'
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
  /** Cuál de los archivos del reporte; sin él, el primero. */
  order?: number
}

interface EvidenceLinksProps extends Omit<EvidenceLinkProps, 'evidence' | 'order'> {
  /** El primer archivo. */
  evidence: EvidenceInfo
  /** Todos los archivos, en orden. */
  files?: EvidenceInfo[]
}

const IMAGE_NAME = /\.(jpe?g|png|gif|webp)$/i

/** Los archivos de evidencia de un reporte (hasta tres), cada uno con su miniatura y su descarga. */
export function EvidenceLinks({ evidence, files, label, ...props }: EvidenceLinksProps) {
  const list = files ?? [evidence]

  return (
    <ul className="space-y-3">
      {list.map((file, index) => (
        <li key={file.orden ?? index}>
          <EvidenceLink
            {...props}
            evidence={file}
            order={file.orden}
            label={label !== undefined && list.length > 1 ? `${label} ${index + 1} de ${list.length}` : label}
          />
        </li>
      ))}
    </ul>
  )
}

/** Archivo descargable con la sesión; si ya no está en el servidor lo dice en lugar de ofrecer la descarga. */
export function EvidenceLink({ id, evidence, fetcher = getRiskCenterEvidence, label, order }: EvidenceLinkProps) {
  const { open, status, message } = useEvidenceDownload(id, evidence.nombre_archivo, fetcher, order)
  const isImage = IMAGE_NAME.test(evidence.nombre_archivo)
  const Icon = /\.pdf$/i.test(evidence.nombre_archivo) ? FileText : Paperclip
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
    <div className="flex items-start gap-3">
      {isImage ? (
        <LazyThumbnail
          source={`${id}-${order ?? 1}-${evidence.nombre_archivo}`}
          load={(signal) => fetcher(id, signal, order)}
          alt=""
          fallback={<FileImage className="size-5" aria-hidden="true" />}
        />
      ) : null}
      <div className="min-w-0 space-y-1">
        <button
          type="button"
          onClick={open}
          disabled={status === 'loading'}
          className="flex items-center gap-2 text-left text-sm font-medium text-brand-deep underline-offset-4 hover:underline focus-visible:underline disabled:opacity-60"
        >
          {!isImage && <Icon className="size-4 shrink-0" aria-hidden="true" />}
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
    </div>
  )
}
