import { useEffect, useRef, useState } from 'react'
import bertoWaving from '@/assets/logos/berto-cuerpo-saludo-oscuro-animado.svg'
import umssMono from '@/assets/logos/umss-teal.png'
import { cn } from '@/lib/utils'
import { FINE_POINTER_QUERY, matchesMedia } from '../lib/media'

/** Lo que dice Berto cuando el mouse se le acerca; uno distinto cada vez. */
export const BERTO_MESSAGES = [
  '¡No hagas trampa!',
  'Te estoy viendo.',
  'Un solo ojo, y no se me escapa nada.',
  'Aquí se entra en orden.'
]

/** Tiempo que el globo sigue visible después de que el mouse se aleja. */
const HIDE_DELAY_MS = 1200

/**
 * Berto de cuerpo entero saludando, para el panel de ingreso (solo pantallas grandes).
 *
 * Con mouse, al acercarse dice una frase en un globo. El área que lo detecta es algo mayor que el dibujo
 * (`p-8` compensado con `-m-8`), para que reaccione al acercarse y no solo al tocarlo. Las frases son un
 * guiño decorativo: no las anuncia el lector de pantalla.
 */
export function BertoGreeting({ className }: { className?: string }) {
  const [message, setMessage] = useState<string | null>(null)
  const nextMessage = useRef(0)
  const hideTimer = useRef<number | undefined>(undefined)

  useEffect(() => () => window.clearTimeout(hideTimer.current), [])

  function handleEnter() {
    if (!matchesMedia(FINE_POINTER_QUERY)) return

    window.clearTimeout(hideTimer.current)
    if (message !== null) return

    setMessage(BERTO_MESSAGES[nextMessage.current % BERTO_MESSAGES.length])
    nextMessage.current += 1
  }

  function handleLeave() {
    window.clearTimeout(hideTimer.current)
    hideTimer.current = window.setTimeout(() => setMessage(null), HIDE_DELAY_MS)
  }

  return (
    <div
      data-testid="berto-saludo"
      onPointerEnter={handleEnter}
      onPointerLeave={handleLeave}
      className={cn('relative -m-8 w-fit p-8', className)}
    >
      {/* El globo se ubica respecto del dibujo, no del área de detección. */}
      <div className="relative">
        <img src={bertoWaving} alt="" className="h-48 w-auto xl:h-60" />

        {message !== null && (
          <div
            aria-hidden="true"
            className={cn(
              // Sale de arriba a la derecha de la cabeza (que termina en el 81 % del ancho y empieza en el 12 %
              // del alto) y crece hacia arriba: así no tapa la mano que saluda, ni con una frase larga. En
              // tablet el ancho máximo es menor porque el panel mide 360 px.
              'pointer-events-none absolute bottom-[86%] left-[64%] flex w-max max-w-52 items-center gap-2.5 xl:max-w-72',
              'origin-bottom-left rounded-2xl border-2 border-sb-sub bg-on-solid py-2 pr-3.5 pl-2.5 shadow-sm',
              'font-brand text-sm leading-5 font-semibold text-sidebar xl:text-base xl:leading-6',
              'motion-safe:animate-in motion-safe:fade-in-0 motion-safe:zoom-in-90'
            )}
          >
            {/* Pico del globo, apuntando a la cabeza. */}
            <span className="absolute -bottom-[7px] left-5 size-3 rotate-45 border-r-2 border-b-2 border-sb-sub bg-on-solid" />
            <img src={umssMono} alt="" className="relative h-8 w-auto flex-none xl:h-10" />
            <span className="relative">{message}</span>
          </div>
        )}
      </div>
    </div>
  )
}
