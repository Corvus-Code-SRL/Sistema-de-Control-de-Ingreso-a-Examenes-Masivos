import { useEffect, useMemo, useState } from 'react'
import { Check, ClipboardCopy, Download, MessageCircle, Send, Share2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  buildShareMessage,
  canNativeShare,
  shareFileName,
  telegramShareUrl,
  whatsappShareUrl,
  type ShareableCredentials,
} from '../lib/credentialsShare'
import {
  COPIED_ALL_LABEL,
  COPY_ALL_LABEL,
  COPY_FAILED_NOTICE,
  DOWNLOAD_LABEL,
  SHARE_LABEL,
  SHARE_SECTION_LABEL,
  SHARE_TELEGRAM_LABEL,
  SHARE_TITLE,
  SHARE_WHATSAPP_LABEL,
} from '../lib/temporaryAssistantTexts'

interface CredentialsShareActionsProps {
  credentials: ShareableCredentials
}

/**
 * Formas de entregar el código y la contraseña a quien usará la cuenta, sin salir del diálogo: compartir con el
 * menú del sistema (o WhatsApp y Telegram si el navegador no lo ofrece), copiar todo o descargar un .txt.
 *
 * Todo ocurre en el navegador: la contraseña no se guarda ni se envía a ningún endpoint de SCIEM.
 */
export function CredentialsShareActions({ credentials }: CredentialsShareActionsProps) {
  const message = useMemo(() => buildShareMessage(credentials), [credentials])
  const [copied, setCopied] = useState<'idle' | 'copied' | 'failed'>('idle')
  const nativeShare = canNativeShare(message)

  useEffect(() => {
    if (copied === 'idle') return

    const timer = setTimeout(() => setCopied('idle'), 2500)

    return () => clearTimeout(timer)
  }, [copied])

  async function share() {
    try {
      await navigator.share({ title: SHARE_TITLE, text: message })
    } catch {
      // Cerrar el menú de compartir sin elegir nada no es un error que haya que mostrar.
    }
  }

  async function copyAll() {
    try {
      await navigator.clipboard.writeText(message)
      setCopied('copied')
    } catch {
      setCopied('failed')
    }
  }

  function download() {
    const url = URL.createObjectURL(new Blob([message], { type: 'text/plain;charset=utf-8' }))
    const link = document.createElement('a')

    link.href = url
    link.download = shareFileName(credentials.code)
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(url)
  }

  return (
    <section aria-label={SHARE_SECTION_LABEL} className="space-y-2">
      <p className="text-sm font-medium text-foreground">{SHARE_SECTION_LABEL}</p>

      <div className="flex flex-wrap gap-2">
        {nativeShare ? (
          <Button type="button" variant="outline" size="sm" onClick={() => void share()}>
            <Share2 aria-hidden="true" />
            {SHARE_LABEL}
          </Button>
        ) : (
          <>
            <Button type="button" variant="outline" size="sm" asChild>
              <a href={whatsappShareUrl(message)} target="_blank" rel="noopener noreferrer">
                <MessageCircle aria-hidden="true" />
                {SHARE_WHATSAPP_LABEL}
              </a>
            </Button>
            <Button type="button" variant="outline" size="sm" asChild>
              <a href={telegramShareUrl(message)} target="_blank" rel="noopener noreferrer">
                <Send aria-hidden="true" />
                {SHARE_TELEGRAM_LABEL}
              </a>
            </Button>
          </>
        )}

        <Button type="button" variant="outline" size="sm" onClick={() => void copyAll()}>
          {copied === 'copied' ? <Check aria-hidden="true" /> : <ClipboardCopy aria-hidden="true" />}
          {copied === 'copied' ? COPIED_ALL_LABEL : COPY_ALL_LABEL}
        </Button>

        <Button type="button" variant="outline" size="sm" onClick={download}>
          <Download aria-hidden="true" />
          {DOWNLOAD_LABEL}
        </Button>
      </div>

      {copied === 'failed' && (
        <p role="alert" className="text-sm text-danger">
          {COPY_FAILED_NOTICE}
        </p>
      )}
    </section>
  )
}
