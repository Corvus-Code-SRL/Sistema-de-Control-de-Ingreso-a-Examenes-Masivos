export interface ExamClockSync {
  serverNowMs: number;
  sampledMonoMs: number;
  /** Reloj del dispositivo al tomar la muestra; solo sirve para medir cuánto estuvo dormido. */
  sampledWallMs?: number;
}

/** Diferencias menores son redondeo entre los dos relojes, no una suspensión. */
const MIN_SLEEP_MS = 2_000;

/**
 * Tiempo que el reloj monótono no contó porque el dispositivo estaba suspendido (pasa en algunos celulares al
 * bloquear la pantalla). Va en segundos enteros para que el vencimiento no cambie en cada lectura.
 */
export function sleptMs(sync: ExamClockSync): number {
  if (sync.sampledWallMs === undefined) return 0;

  const gap = (Date.now() - sync.sampledWallMs) - (performance.now() - sync.sampledMonoMs);

  return gap >= MIN_SLEEP_MS ? Math.floor(gap / 1000) * 1000 : 0;
}

/**
 * Calcula el tiempo restante utilizando la hora del servidor
 * y el tiempo monotónico transcurrido en el navegador.
 *
 * No depende de Date.now() del dispositivo.
 */
export function remainingExamSeconds(
  endAtIso: string,
  sync: ExamClockSync,
  currentMonoMs: number
): number {
  const endMs = Date.parse(endAtIso);

  if (!Number.isFinite(endMs)) {
    return 0;
  }

  const elapsedMs = Math.max(
    0,
    currentMonoMs - sync.sampledMonoMs
  );

  const estimatedServerNowMs =
    sync.serverNowMs + elapsedMs;

  return Math.max(
    0,
    Math.ceil((endMs - estimatedServerNowMs) / 1000)
  );
}
