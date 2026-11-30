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

- Intervalo de 3 segundos con la pestaña visible, 10 con la pestaña oculta, y nunca por debajo de 2 segundos.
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

## Pendiente (revisado el 30/11/2026)

El hook compartido del frontend (`useRedControl()`, como lo nombra el README) **no existe**. Hoy montan su
propio temporizador, entre otros, `entry-control/hooks/useEntryStatus.ts`,
`entry-control/hooks/useLateEntryRequests.ts`, `entry-control/pages/OpenEntryControlsPage.tsx`,
`exams/pages/ExamInProgressPage.tsx` e `identity-link-requests/pages/IdentityLinkRequestsPage.tsx`. Unificarlos
es un `refactor/` aparte, que se coordina con el equipo.
