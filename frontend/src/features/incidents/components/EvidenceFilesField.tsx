import { useEffect, useRef, useState, type ChangeEvent } from 'react'
import { Camera, FileText, RefreshCw, Upload, UserRound, X } from 'lucide-react'
import { FilePicker } from '@/components/common/FilePicker'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { MAX_PHOTO_MB, MAX_REPORT_FILES } from '@/config/uploads'
import { EVIDENCE_MESSAGES, EVIDENCE_TYPES, evidenceError } from '../utils/evidenceFiles'

interface EvidenceFilesFieldProps {
  id: string
  files: File[]
  error?: string
  disabled?: boolean
  /** `error` explica por qué no entró alguno de los archivos elegidos; null si entraron todos. */
  onChange: (files: File[], error: string | null) => void
}

/**
 * Evidencia de un reporte: hasta tres fotos o PDF. «Tomar foto» abre la cámara trasera del celular y «Cargar foto»,
 * los archivos o la galería. Un archivo inválido no se agrega.
 */
export function EvidenceFilesField({ id, files, error, disabled = false, onChange }: EvidenceFilesFieldProps) {
  const cameraRef = useRef<HTMLInputElement>(null)
  const filesRef = useRef<HTMLInputElement>(null)
  /** Posición que se está reemplazando; null cuando se agregan archivos. */
  const replacing = useRef<number | null>(null)
  const full = files.length >= MAX_REPORT_FILES

  function choose(input: HTMLInputElement | null, position: number | null) {
    replacing.current = position
    input?.click()
  }

  function handleChange(event: ChangeEvent<HTMLInputElement>) {
    const selected = Array.from(event.target.files ?? [])
    // Se limpia el input para que elegir el mismo archivo otra vez vuelva a disparar el cambio.
    event.target.value = ''
    const position = replacing.current
    replacing.current = null

    if (selected.length === 0) return

    if (position !== null) {
      const problem = evidenceError(selected[0])
      onChange(problem ? files : files.map((file, index) => (index === position ? selected[0] : file)), problem)
      return
    }

    const valid = selected.filter((file) => evidenceError(file) === null)
    const rejected = selected.map(evidenceError).find((problem) => problem !== null) ?? null
    const room = MAX_REPORT_FILES - files.length
    onChange([...files, ...valid.slice(0, room)], valid.length > room ? EVIDENCE_MESSAGES.count : rejected)
  }

  const describedBy = [`${id}-hint`, `${id}-help`, error ? `${id}-error` : null].filter(Boolean).join(' ')

  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2">
        <Label htmlFor={id}>Evidencia (opcional)</Label>
        <span className="sciem-tnum text-xs text-muted-foreground" aria-live="polite">
          {files.length} de {MAX_REPORT_FILES}
        </span>
      </div>
      <p id={`${id}-hint`} className="flex items-center gap-1.5 text-sm font-medium text-info">
        <UserRound className="size-4 shrink-0" aria-hidden="true" />
        Se sugiere tomar foto del rostro de la persona
      </p>

      <FilePicker
        ref={filesRef}
        id={id}
        accept={['.jpg', '.jpeg', '.png', '.pdf', ...EVIDENCE_TYPES].join(',')}
        multiple
        disabled={disabled}
        onChange={handleChange}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
      />
      <FilePicker
        ref={cameraRef}
        id={`${id}-camera`}
        accept="image/jpeg,image/png"
        capture="environment"
        tabIndex={-1}
        aria-hidden="true"
        disabled={disabled}
        onChange={handleChange}
      />
      <div className="grid grid-cols-2 gap-2">
        <Button type="button" variant="outline" size="lg" disabled={disabled || full}
          onClick={() => choose(cameraRef.current, null)}>
          <Camera data-icon="inline-start" />
          Tomar foto
        </Button>
        <Button type="button" variant="outline" size="lg" disabled={disabled || full}
          onClick={() => choose(filesRef.current, null)}>
          <Upload data-icon="inline-start" />
          Cargar foto
        </Button>
      </div>

      {files.length > 0 && (
        <ul className="grid grid-cols-3 gap-2" aria-label="Archivos adjuntos">
          {files.map((file, index) => (
            <li key={`${index}-${file.name}-${file.lastModified}`} className="min-w-0 rounded-lg border bg-muted/50 p-1.5">
              <FilePreview file={file} position={index + 1} />
              <p className="mt-1 truncate text-xs font-medium" title={file.name}>{file.name}</p>
              <p className="text-xs text-muted-foreground">{formatSize(file.size)}</p>
              <div className="mt-1 flex justify-between">
                <Button type="button" variant="ghost" size="icon-sm" disabled={disabled}
                  onClick={() => choose(filesRef.current, index)} aria-label={`Reemplazar archivo ${index + 1}`}>
                  <RefreshCw />
                </Button>
                <Button type="button" variant="ghost" size="icon-sm" disabled={disabled}
                  onClick={() => onChange(files.filter((_, other) => other !== index), null)}
                  aria-label={`Quitar archivo ${index + 1}`}>
                  <X />
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}

      <p id={`${id}-help`} className="text-xs text-muted-foreground">
        JPG, PNG o PDF, hasta {MAX_PHOTO_MB} MB cada uno. Máximo {MAX_REPORT_FILES} archivos.
      </p>
      {error && <p id={`${id}-error`} role="alert" className="text-sm text-danger-fg">{error}</p>}
    </div>
  )
}

/** La foto elegida, o un icono de documento para un PDF. */
function FilePreview({ file, position }: { file: File; position: number }) {
  const [url, setUrl] = useState<string | null>(null)

  useEffect(() => {
    if (!file.type.startsWith('image/') || typeof URL.createObjectURL !== 'function') return undefined

    const objectUrl = URL.createObjectURL(file)
    setUrl(objectUrl)

    return () => URL.revokeObjectURL(objectUrl)
  }, [file])

  return (
    <span className="flex aspect-square w-full items-center justify-center overflow-hidden rounded-md bg-muted">
      {url
        ? <img src={url} alt={`Vista previa del archivo ${position}`} className="size-full object-cover" />
        : <FileText className="size-6 text-muted-foreground" aria-hidden="true" />}
    </span>
  )
}

function formatSize(bytes: number): string {
  return `${(bytes / 1024 / 1024).toLocaleString('es-BO', { maximumFractionDigits: 2 })} MB`
}
