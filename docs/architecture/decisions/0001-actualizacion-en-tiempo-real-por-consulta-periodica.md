# ADR 0001 — Actualización en tiempo real por consulta periódica

**Estado:** aceptada.

## Contexto

El control de ingreso, el seguimiento del examen y las incidencias tienen que reflejar sin recargar lo que
hacen otros dispositivos (otro auxiliar registra un ingreso, se reporta una incidencia).

Se evaluó WebSockets con Redis. El servidor del laboratorio de la UMSS solo mantiene abiertos los puertos de
PHP, PostgreSQL y unos pocos más: no hay lugar para el puerto adicional ni para el proceso permanente que ese
enfoque necesita.

## Decisión

Las pantallas se actualizan por **consulta periódica** (*polling*) contra la API.

- Cada pantalla fija su intervalo según lo urgente que es su dato (hoy entre 2 y 20 segundos; el examen en curso,
  2 s; el control de ingreso, 5 s), nunca por debajo de 2 segundos. Con la pestaña oculta no se consulta.
- El endpoint de estado se cachea 2 segundos y responde «sin cambios» cuando la versión del cliente coincide
  con la actual. No es opcional: sin ello cada sondeo reejecuta la consulta agregada.
- Las consultas periódicas tienen su propio limitador (`sciem.rate_limits.polling`), aparte del de las acciones.
- El sondeo debería vivir en un solo lugar por lado: `RedControlService` en el backend y un hook compartido en
  el frontend. Si cada pantalla sondea por su cuenta, las peticiones se multiplican por pantalla abierta y el
  objetivo de rendimiento de RNF-14 se cae.

## Consecuencias

- No hace falta infraestructura adicional en el servidor: funciona con PHP y PostgreSQL.
- La latencia percibida es de hasta un intervalo (3 s), aceptable para el control de ingreso.
- La carga crece con el número de pantallas abiertas; se contiene con la caché de 2 s y el limitador.

## Implementación en el frontend (30/11/2026)

Todo sondeo a la API pasa por `src/hooks/usePolling.ts` (rama `refactor/unificar-consulta-periodica`). Cada
pantalla conserva su lógica de datos; el hook se ocupa de la mecánica común:

- programa el siguiente turno cuando termina el anterior: nunca hay dos consultas a la vez;
- con la pestaña oculta no consulta y, al volver, consulta de inmediato (en lugar del intervalo de 10 s con la
  pestaña oculta: no consultar es más barato y el dato se refresca apenas la persona vuelve);
- cancela la petición en curso al desmontar, deshabilitar o cambiar de examen o búsqueda;
- el intervalo nunca baja de 2 s (`MIN_POLL_INTERVAL_MS`);
- cada turno puede pedir otra espera (Retry-After de un 429, retroceso tras un error) o pausarse.

Lo usan: `useEntryStatus`, `useLateEntryRequests` y `OpenEntryControlsPage` (control de ingreso),
`ExamInProgressPage`, `useExamTimers`, `useExamAttendancePolling` y `useExamSchedules` (exámenes; el horario
oficial de HU-047, con intervalo activo e inactivo según `VITE_EXAM_SCHEDULE_POLL_*`), `useExamSituationWorkspace`
(incidencias) e `IdentityLinkRequestsPage`. Los relojes locales (cuentas regresivas, la hora en pantalla) no
consultan la API y no pasan por el hook.

**Regla:** ninguna pantalla nueva programa su propio `setInterval`/`setTimeout` contra la API; usa `usePolling`.
