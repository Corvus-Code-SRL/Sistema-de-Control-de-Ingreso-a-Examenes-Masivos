import { IMAGE_MAX_EDGE, IMAGE_QUALITY } from '@/config/uploads'

/** Los PNG pueden traer transparencia: los reduce el servidor. */
const RESIZABLE_TYPES = ['image/jpeg', 'image/webp']

/**
 * Reduce una foto antes de subirla, ya derecha según su orientación EXIF y sin metadatos. Si la foto ya es
 * pequeña, no conviene o el navegador no puede, devuelve el mismo archivo: nunca impide la subida (el servidor
 * comprime igual).
 */
export async function downscaleImage(file: File): Promise<File> {
  if (!RESIZABLE_TYPES.includes(file.type) || typeof createImageBitmap !== 'function') return file

  try {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })

    try {
      const scale = IMAGE_MAX_EDGE / Math.max(bitmap.width, bitmap.height)

      if (scale >= 1) return file

      const canvas = document.createElement('canvas')
      canvas.width = Math.max(1, Math.round(bitmap.width * scale))
      canvas.height = Math.max(1, Math.round(bitmap.height * scale))
      const context = canvas.getContext('2d')

      if (!context) return file

      context.imageSmoothingQuality = 'high'
      context.fillStyle = 'white'
      context.fillRect(0, 0, canvas.width, canvas.height)
      context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)

      const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', IMAGE_QUALITY))

      if (!blob || blob.type !== 'image/jpeg' || blob.size >= file.size) return file

      const name = `${file.name.replace(/\.[^.]*$/, '')}.jpg`

      return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified })
    } finally {
      bitmap.close()
    }
  } catch {
    return file
  }
}
