import { useCallback, useEffect, useRef } from 'react'

/**
 * Consulta periódica a la API (ADR 0001): el único lugar del frontend que programa un sondeo.
 *
 * Cada pantalla conserva su lógica de datos en `task`; este hook se ocupa de la mecánica común:
 * - el siguiente turno se programa cuando termina el anterior, así que nunca hay dos consultas a la vez;
 * - con la pestaña oculta no consulta, y al volver consulta de inmediato;
 * - al desmontar, deshabilitar o cambiar `resetKey` cancela la petición en curso (`signal`);
 * - el intervalo nunca baja de `MIN_POLL_INTERVAL_MS`;
 * - varios disparos seguidos (volver a la pestaña, recuperar el foco, `refreshNow`) se juntan en un solo turno.
 *
 * El turno recibe por qué corre (`trigger`) y puede devolver `{ delayMs }` para esperar otra cosa la próxima
 * vez (Retry-After de un 429, retroceso tras un error) o `{ stop: true }` para pausarse hasta que la pestaña
 * vuelva a verse, se llame a `refreshNow` o cambie `resetKey`.
 */

export const MIN_POLL_INTERVAL_MS = 2000

export type PollStep = { delayMs?: number; stop?: boolean } | void

/** `start`: inicio del ciclo · `interval`: turno programado · `visible`: la pestaña volvió · `manual`: `refreshNow`. */
export type PollTrigger = 'start' | 'interval' | 'visible' | 'manual'

export interface UsePollingOptions {
  /** Espera normal entre consultas, en milisegundos. */
  intervalMs: number
  /** `false` detiene el sondeo (y cancela la consulta en curso). Por defecto `true`. */
  enabled?: boolean
  /** Consultar apenas empieza el ciclo. Por defecto `true`. Se lee al empezar cada ciclo: cambiarlo no lo reinicia. */
  immediate?: boolean
  /** Sin `immediate`: espera antes del primer turno (p. ej. para no consultar en cada tecla). */
  initialDelayMs?: number
  /** Al cambiar, el ciclo empieza de cero (otro examen, otra búsqueda). */
  resetKey?: unknown
}

export interface PollingControls {
  /** Pide un turno ya (o apenas termine el que está en curso). Sin efecto con la pestaña oculta. */
  refreshNow: () => void
}

// Tope de setTimeout en los navegadores (unos 24,8 días): un valor mayor se dispararía de inmediato.
const MAX_TIMEOUT_MS = 2 ** 31 - 1

export function usePolling(
  task: (signal: AbortSignal, trigger: PollTrigger) => Promise<PollStep>,
  options: UsePollingOptions,
): PollingControls {
  const { intervalMs, enabled = true, immediate = true, initialDelayMs = 0, resetKey } = options
  const latestTask = useRef(task)
  const start = useRef({ immediate, initialDelayMs })
  const manual = useRef<() => void>(() => undefined)

  // La tarea y el modo de arranque cambian entre renders; el ciclo los lee de aquí para no reiniciarse.
  useEffect(() => {
    latestTask.current = task
    start.current = { immediate, initialDelayMs }
  })

  useEffect(() => {
    if (!enabled) return undefined

    const controller = new AbortController()
    const interval = Math.max(intervalMs, MIN_POLL_INTERVAL_MS)
    let timer: ReturnType<typeof setTimeout> | undefined
    let inFlight = false
    let stopped = false
    // Un disparo que llegó durante una consulta: se atiende apenas termine.
    let pending: PollTrigger | null = null

    function schedule(delay: number, trigger: PollTrigger) {
      clearTimeout(timer)
      if (stopped || controller.signal.aborted || document.hidden) return
      // Si al vencer la pestaña ya está oculta (sin que llegara el evento), no consulta: la retoma `request`.
      timer = setTimeout(() => {
        if (!document.hidden) void run(trigger)
      }, Math.min(Math.max(delay, 0), MAX_TIMEOUT_MS))
    }

    async function run(trigger: PollTrigger) {
      if (inFlight || controller.signal.aborted) return
      inFlight = true
      let next = interval

      try {
        const step = await latestTask.current(controller.signal, trigger)
        if (step?.stop) stopped = true
        if (step?.delayMs !== undefined) next = step.delayMs
      } catch {
        // Cada pantalla muestra sus propios errores; aquí solo importa que el ciclo siga.
      } finally {
        inFlight = false
      }

      if (pending) {
        const trigger = pending
        pending = null
        stopped = false
        schedule(0, trigger)
      } else {
        schedule(next, 'interval')
      }
    }

    /** Disparo fuera del intervalo: se agrupa con los que lleguen en el mismo instante. */
    function request(trigger: PollTrigger) {
      if (controller.signal.aborted || document.hidden) return
      if (inFlight) {
        pending = trigger
        return
      }
      stopped = false
      schedule(0, trigger)
    }

    function onVisibilityChange() {
      if (document.hidden) clearTimeout(timer)
      else request('visible')
    }

    manual.current = () => request('manual')
    document.addEventListener('visibilitychange', onVisibilityChange)

    if (start.current.immediate) void run('start')
    else schedule(start.current.initialDelayMs, 'start')

    return () => {
      manual.current = () => undefined
      document.removeEventListener('visibilitychange', onVisibilityChange)
      clearTimeout(timer)
      controller.abort()
    }
  }, [enabled, intervalMs, resetKey])

  const refreshNow = useCallback(() => manual.current(), [])

  return { refreshNow }
}
