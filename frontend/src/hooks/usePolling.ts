import { useCallback, useEffect, useRef } from 'react'

/**
 * Consulta periódica a la API (ADR 0001): el único lugar del frontend que programa un sondeo.
 *
 * Cada pantalla conserva su lógica de datos en `task`; este hook se ocupa de la mecánica común:
 * - el siguiente turno se programa cuando termina el anterior, así que nunca hay dos consultas a la vez;
 * - con la pestaña oculta no consulta, y al volver consulta de inmediato;
 * - al desmontar, deshabilitar o cambiar `resetKey` cancela la petición en curso (`signal`);
 * - el intervalo nunca baja de `MIN_POLL_INTERVAL_MS` (2 s): uno menor (p. ej. desde una variable `VITE_*`)
 *   se sube a ese valor;
 * - varios disparos seguidos (volver a la pestaña, `refreshNow`) se juntan en un solo turno. El hook no
 *   escucha el foco de la ventana: quien lo necesite llama a `refreshNow` desde su propio listener.
 *
 * El turno recibe por qué corre (`trigger`) y puede devolver:
 * - `{ delayMs }`: espera otra cosa antes del siguiente turno automático (p. ej. el retroceso tras un error de
 *   red). Solo separa el ciclo automático: volver a la pestaña o `refreshNow` consultan de inmediato;
 * - `{ retryAfterMs }`: espera que impone el servidor (Retry-After de un 429). Ningún disparo consulta antes de
 *   que venza, ni el automático, ni el de visibilidad, ni `refreshNow`: el que llegue entre tanto se difiere
 *   hasta el vencimiento. No tiene tope, porque lo fija el servidor. Sobrevive a un cambio de `intervalMs` y
 *   se descarta al cambiar `resetKey`, al deshabilitar o al desmontar;
 * - `{ stop: true }`: se pausa hasta que la pestaña vuelva a verse, se llame a `refreshNow` o cambie `resetKey`
 *   (así que una pantalla detenida por un 409 consulta una vez más al volver a la pestaña).
 */

export const MIN_POLL_INTERVAL_MS = 2000

export type PollStep = { delayMs?: number; retryAfterMs?: number; stop?: boolean } | void

/** `start`: inicio del ciclo · `interval`: turno programado · `visible`: la pestaña volvió · `manual`: `refreshNow`. */
export type PollTrigger = 'start' | 'interval' | 'visible' | 'manual'

export interface UsePollingOptions {
  /** Espera normal entre consultas, en milisegundos. Menos de `MIN_POLL_INTERVAL_MS` se sube a ese mínimo. */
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

/** La espera que impuso el servidor: vive entre ciclos, porque un cambio de `intervalMs` reinicia el ciclo. */
interface RetryWait {
  active: boolean
  timer: ReturnType<typeof setTimeout> | undefined
  /** El último disparo que llegó durante la espera: se atiende al vencer. */
  deferred: PollTrigger | null
  /** Sube al descartar la espera (otro `resetKey`, deshabilitado, desmontado) para ignorar respuestas viejas. */
  generation: number
  /** Atiende un disparo diferido en el ciclo vigente. */
  resume: (trigger: PollTrigger) => void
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
  const wait = useRef<RetryWait>({ active: false, timer: undefined, deferred: null, generation: 0, resume: () => undefined })

  // La tarea y el modo de arranque cambian entre renders; el ciclo los lee de aquí para no reiniciarse.
  useEffect(() => {
    latestTask.current = task
    start.current = { immediate, initialDelayMs }
  })

  // La espera del servidor solo se descarta cuando el ciclo cambia de verdad, no al cambiar `intervalMs`.
  useEffect(() => () => {
    const current = wait.current
    clearTimeout(current.timer)
    current.active = false
    current.deferred = null
    current.generation += 1
  }, [enabled, resetKey])

  useEffect(() => {
    if (!enabled) return undefined

    const controller = new AbortController()
    const interval = Math.max(intervalMs, MIN_POLL_INTERVAL_MS)
    const generation = wait.current.generation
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

    /**
     * Atiende un disparo ya permitido: apenas termine la consulta en curso o en el siguiente turno del reloj, para
     * juntar los que lleguen en el mismo instante. Con `now` consulta sin esa demora (al vencer una espera).
     */
    function dispatch(trigger: PollTrigger, now = false) {
      if (inFlight) {
        pending = trigger
        return
      }
      stopped = false
      if (now && !controller.signal.aborted) {
        clearTimeout(timer)
        void run(trigger)
      } else {
        schedule(0, trigger)
      }
    }

    /** Arranca la espera que impone el servidor; reemplaza a la anterior si llega otra. */
    function holdFor(ms: number) {
      const current = wait.current
      if (generation !== current.generation) return
      clearTimeout(current.timer)
      current.active = true
      current.timer = setTimeout(() => {
        const trigger = current.deferred
        current.active = false
        current.deferred = null
        if (trigger) current.resume(trigger)
      }, Math.min(Math.max(ms, 0), MAX_TIMEOUT_MS))
    }

    async function run(trigger: PollTrigger) {
      if (inFlight || controller.signal.aborted) return
      inFlight = true
      let next = interval

      try {
        const step = await latestTask.current(controller.signal, trigger)
        if (step?.stop) stopped = true
        if (step?.delayMs !== undefined) next = step.delayMs
        if (step?.retryAfterMs !== undefined) {
          holdFor(step.retryAfterMs)
          next = step.delayMs === undefined ? step.retryAfterMs : Math.max(step.delayMs, step.retryAfterMs)
        }
      } catch {
        // Cada pantalla muestra sus propios errores; aquí solo importa que el ciclo siga.
      } finally {
        inFlight = false
      }

      if (pending) {
        const trigger = pending
        pending = null
        if (wait.current.active) wait.current.deferred = trigger
        else dispatch(trigger)
      } else {
        schedule(next, 'interval')
      }
    }

    /** Disparo fuera del intervalo: se agrupa con los que lleguen en el mismo instante. */
    function request(trigger: PollTrigger) {
      if (controller.signal.aborted || document.hidden) return
      if (wait.current.active) {
        wait.current.deferred = trigger
        return
      }
      dispatch(trigger)
    }

    function onVisibilityChange() {
      if (document.hidden) clearTimeout(timer)
      else request('visible')
    }

    manual.current = () => request('manual')
    wait.current.resume = (trigger) => {
      if (!controller.signal.aborted && !document.hidden) dispatch(trigger, true)
    }
    document.addEventListener('visibilitychange', onVisibilityChange)

    if (start.current.immediate) void run('start')
    else schedule(start.current.initialDelayMs, 'start')

    return () => {
      manual.current = () => undefined
      wait.current.resume = () => undefined
      document.removeEventListener('visibilitychange', onVisibilityChange)
      clearTimeout(timer)
      controller.abort()
    }
  }, [enabled, intervalMs, resetKey])

  const refreshNow = useCallback(() => manual.current(), [])

  return { refreshNow }
}
