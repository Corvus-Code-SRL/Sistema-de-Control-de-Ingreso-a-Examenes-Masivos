import { useEffect, useState } from 'react'
import { useMediaQuery } from '@/hooks/useMediaQuery'

/** El corte `lg` de Tailwind. */
export const DESKTOP_QUERY = '(min-width: 64rem)'

/** Cambiarlos de sitio los vuelve a montar: con un diálogo de HU-047 abierto o el foco dentro, se perdería. */
function controlsInUse(): boolean {
  return document.querySelector('[data-exam-schedule-dialog]') !== null
    || document.activeElement?.closest('[data-exam-closing]') != null
}

/**
 * Dónde van terminar y ampliar: `true` en la cabecera (escritorio), `false` al final (móvil). Si la ventana cruza
 * el corte mientras se están usando, se quedan donde están hasta que se cierre el diálogo y salga el foco.
 */
export function useFinishPlacement(): boolean {
  const desktop = useMediaQuery(DESKTOP_QUERY)
  const [placed, setPlaced] = useState(desktop)

  useEffect(() => {
    if (desktop === placed) return

    let pending: number | undefined
    function move() {
      if (!controlsInUse()) setPlaced(desktop)
    }
    // Se espera un turno: al cerrarse un diálogo, primero se devuelve el foco a quien lo abrió.
    function retry() {
      window.clearTimeout(pending)
      pending = window.setTimeout(move, 0)
    }

    const observer = new MutationObserver(retry)
    observer.observe(document.body, { childList: true, subtree: true })
    document.addEventListener('focusout', retry)
    move()

    return () => {
      window.clearTimeout(pending)
      observer.disconnect()
      document.removeEventListener('focusout', retry)
    }
  }, [desktop, placed])

  return placed
}
