import { useEffect, useRef, useState, type ChangeEvent } from 'react'
import { Camera, Images } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { MAX_PHOTO_MB } from '@/config/uploads'
import {
  exceedsPhotoResolution, formatFileSize, MESSAGES, PHOTO_TYPES, validatePhoto,
} from '../lib/identityValidation'
import { FilePicker } from '@/components/common/FilePicker'
import { downscaleImage } from '@/lib/downscaleImage'

interface FacePhotoFieldProps {
  file: File | null
  error?: string
  disabled?: boolean
  onChange: (file: File | null, error: string | null) => void
}

/** Campo de la galería o los archivos; es el que nombra la etiqueta. */
export const PHOTO_INPUT_ID = 'registro-identidad-foto'
/** Campo que abre directo la cámara frontal del celular. */
export const CAMERA_INPUT_ID = 'registro-identidad-foto-camara'
const PHOTO_ERROR_ID = 'registro-identidad-foto-error'
const PHOTO_HELP_ID = 'registro-identidad-foto-ayuda'

/**
 * Foto del rostro (CA-6 a CA-8). Dos caminos, porque `capture` obliga a usar la cámara y deja fuera la galería:
 * - «Tomar foto»: `capture="user"` abre la cámara frontal del celular, sin exigir HTTPS.
 * - «Elegir de la galería»: el selector de archivos o la galería.
 * Un archivo inválido deja el campo vacío.
 */
export function FacePhotoField({ file, error, disabled = false, onChange }: FacePhotoFieldProps) {
  const galleryRef = useRef<HTMLInputElement>(null)
  const cameraRef = useRef<HTMLInputElement>(null)
  /** Cuenta las elecciones: la revisión de una foto anterior no debe pisar a la última. */
  const selection = useRef(0)
  const [previewUrl, setPreviewUrl] = useState<string | null>(null)

  useEffect(() => {
    if (!file) {
      setPreviewUrl(null)

      return undefined
    }

    const url = URL.createObjectURL(file)
    setPreviewUrl(url)

    return () => URL.revokeObjectURL(url)
  }, [file])

  function handleChange(event: ChangeEvent<HTMLInputElement>) {
    const selected = event.target.files?.[0] ?? null
    // Se limpia el input para que elegir el mismo archivo otra vez vuelva a disparar el cambio.
    event.target.value = ''

    if (!selected) return

    const problem = validatePhoto(selected)
    const current = ++selection.current

    if (problem || typeof createImageBitmap !== 'function') {
      onChange(problem ? null : selected, problem)
      return
    }

    // Una foto de demasiada resolución se acepta si el navegador logra reducirla.
    void exceedsPhotoResolution(selected).then(async (tooLarge) => {
      const photo = tooLarge ? await downscaleImage(selected) : selected

      if (current !== selection.current) return

      const rejected = tooLarge && photo === selected
      onChange(rejected ? null : photo, rejected ? MESSAGES.photoResolution : null)
    })
  }

  const describedBy = [error ? PHOTO_ERROR_ID : null, PHOTO_HELP_ID].filter(Boolean).join(' ')

  return (
    <div className="flex flex-col gap-2">
      <Label htmlFor={PHOTO_INPUT_ID}>
        Fotografía del rostro <span aria-hidden="true">*</span>
      </Label>

      <FilePicker
        ref={galleryRef}
        id={PHOTO_INPUT_ID}
        accept={PHOTO_TYPES.join(',')}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        onChange={handleChange}
      />
      <FilePicker
        ref={cameraRef}
        id={CAMERA_INPUT_ID}
        accept={PHOTO_TYPES.join(',')}
        capture="user"
        tabIndex={-1}
        aria-hidden="true"
        disabled={disabled}
        onChange={handleChange}
      />

      {file && previewUrl ? (
        <div className="flex items-center gap-3 rounded-lg border border-border bg-sunken p-3">
          <img src={previewUrl} alt="Vista previa de su foto" className="h-24 w-20 flex-none rounded-md object-cover" />
          <p className="min-w-0 flex-1 truncate text-sm text-foreground">
            {file.name} · {formatFileSize(file.size)}
          </p>
        </div>
      ) : null}

      <div className="grid gap-2 sm:grid-cols-2">
        <Button
          type="button"
          variant="outline"
          size="lg"
          className={error ? 'border-danger text-danger-fg' : undefined}
          disabled={disabled}
          onClick={() => cameraRef.current?.click()}
        >
          <Camera data-icon="inline-start" />
          {file ? 'Tomar otra' : 'Tomar foto'}
        </Button>
        <Button
          type="button"
          variant="outline"
          size="lg"
          className={error ? 'border-danger text-danger-fg' : undefined}
          disabled={disabled}
          onClick={() => galleryRef.current?.click()}
        >
          <Images data-icon="inline-start" />
          {file ? 'Elegir otra' : 'Elegir de la galería'}
        </Button>
      </div>

      {error ? (
        <p id={PHOTO_ERROR_ID} className="text-xs text-danger-fg">
          {error}
        </p>
      ) : null}
      <p id={PHOTO_HELP_ID} className="text-xs text-muted-foreground">
        JPG o PNG · hasta {MAX_PHOTO_MB} MB. Foto reciente de su rostro, de frente, sin gafas oscuras, gorras ni sombreros.
      </p>
    </div>
  )
}
