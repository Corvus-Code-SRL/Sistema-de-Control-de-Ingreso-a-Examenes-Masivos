import { useEffect, useRef, useState, type ReactNode } from 'react'

interface LazyThumbnailProps {
  /** Identifica el archivo: si cambia, se vuelve a pedir. */
  source: string
  load: (signal: AbortSignal) => Promise<Blob>
  alt: string
  /** Lo que se ve mientras no hay imagen, o si no se pudo cargar. */
  fallback: ReactNode
}

/**
 * Miniatura de una imagen que solo se entrega con la sesión. El servidor no genera miniaturas, así que se
 * descarga el archivo completo y por eso recién se pide cuando entra en pantalla. Sin `IntersectionObserver`
 * queda el icono.
 */
export function LazyThumbnail({ source, load, alt, fallback }: LazyThumbnailProps) {
  const boxRef = useRef<HTMLSpanElement>(null)
  const loader = useRef(load)
  const [visible, setVisible] = useState(false)
  const [url, setUrl] = useState<string | null>(null)

  loader.current = load

  useEffect(() => {
    const box = boxRef.current

    if (!box || typeof IntersectionObserver === 'undefined') return undefined

    const observer = new IntersectionObserver(
      (entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return

        setVisible(true)
        observer.disconnect()
      },
      { rootMargin: '100px' }
    )
    observer.observe(box)

    return () => observer.disconnect()
  }, [])

  useEffect(() => {
    if (!visible) return undefined

    const controller = new AbortController()
    let objectUrl: string | null = null

    loader.current(controller.signal).then(
      (file) => {
        if (controller.signal.aborted || !file.type.startsWith('image/')) return

        objectUrl = URL.createObjectURL(file)
        setUrl(objectUrl)
      },
      // El error se informa al abrir el archivo; aquí solo queda el icono.
      () => undefined
    )

    return () => {
      controller.abort()
      if (objectUrl) URL.revokeObjectURL(objectUrl)
      setUrl(null)
    }
  }, [visible, source])

  return (
    <span
      ref={boxRef}
      className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-md bg-brand-soft text-brand-fg"
    >
      {url ? <img src={url} alt={alt} className="size-full object-cover" /> : fallback}
    </span>
  )
}
