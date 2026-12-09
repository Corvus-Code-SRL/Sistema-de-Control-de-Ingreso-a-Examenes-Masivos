# API de estudiantes con beneficio (HU-057)

Permite registrar que un **estudiante presente** de un examen **En curso** tiene un beneficio. Reemplaza a «Registrar situación excepcional»: ya no hay cambio de ambiente ni observación de identidad (el ambiente real del ingreso lo guarda el control de ingreso, HU-031).

Convenciones: prefijo `/api`, cabecera `Accept: application/json`, token de Sanctum. Las respuestas correctas llevan `data` (y `mensaje` al crear); los errores llevan `message`. Middlewares: `auth:sanctum`, `account.active`, `password.changed`.

| Método | Ruta | Para qué |
|---|---|---|
| GET | `/api/beneficios/examenes` | Exámenes En curso donde puede registrar (paginado, `?page=`) |
| GET | `/api/beneficios/examenes/{examen}/contexto` | Estudiantes presentes y su beneficio, si lo tienen (`?id_ambiente=`, `?q=`, `?page=`) |
| POST | `/api/examenes/{examen}/estudiantes/{estudiante}/beneficios` | Registra el beneficio; no lleva cuerpo |

`{examen}` y `{estudiante}` son de 1 a 9 dígitos. El contexto se consulta cada 5 s, por eso va bajo el limitador `polling`.

## Quién puede usarla

Docente, Docente invitado, Auxiliar y Auxiliar temporal, con el mismo alcance que las incidencias del examen en curso (`access.incidents` más `Role::ENTRY_ASSISTANTS`):

- El docente (creador o colaborador aceptado) ve todos los ambientes de su examen.
- Un Auxiliar o Auxiliar temporal solo ve y registra en **su ambiente** y en **su examen**; otro ambiente u otro examen responde **403**.
- Administrador, otro docente, cuentas deshabilitadas o sin rol: **403**; sin token, **401**.

## Reglas

- **Solo con el examen EN_CURSO.** PROGRAMADO o FINALIZADO responden **409**.
- **Solo estudiantes presentes** (`INGRESO` o `CON_RETRASO`) y **no retirados**; un ausente, sin ingreso o retirado responde **409**.
- **Único por examen y estudiante**: un segundo registro responde **409** («El estudiante ya tiene un beneficio registrado en este examen.»). La base lo respalda con `UNIQUE (id_examen, id_estudiante)`.
- **No se elimina ni se edita**: no existe ninguna ruta para hacerlo.
- Guarda **quién lo registró** (`id_usuario_otorgante`) y **cuándo** (`registrado_en`, con zona horaria). Queda en la bitácora con la acción `REGISTRAR_ESTUDIANTE_BENEFICIO` (módulo «Beneficios»).

## POST /api/examenes/{examen}/estudiantes/{estudiante}/beneficios

```json
{ "mensaje": "Beneficio registrado", "data": { "id_beneficio": 1, "id_examen": 7, "id_estudiante": 19, "registrado_en": "2026-10-30T12:35:00+00:00" } }
```

## GET /api/beneficios/examenes/{examen}/contexto

`data.estudiantes[].beneficio` es `null` mientras no tenga uno; después trae `registrado_en` (ISO 8601) y `otorgante` (nombre de quien lo registró).

## Historial y reporte final

- `GET /api/historial/examenes/{examen}` incluye `beneficios`: `hora` (hora de la sede, `HH:MM`), `cod_sis`, `estudiante` y `registrado_por`.
- `GET /api/examenes/{examen}/reporte-final` incluye la misma lista en `beneficios`; el PDF suma la sección «4. Estudiantes con beneficio» y el Excel la hoja «Beneficios».

## Datos y despliegue

La migración `2026_12_09_000000_create_estudiante_beneficio` crea `estudiante_beneficio` y retira `situacion_examen`:

- `situacion_examen` se elimina en local; en **producción solo si está vacía**. Si tiene filas se conserva y se registra un aviso en el log (el deploy no se detiene): revisar y retirarla a mano.
- Las acciones `CAMBIAR_AMBIENTE` y `OBSERVAR_IDENTIDAD` se eliminan **solo si la bitácora no las usa**.
- La acción nueva se inserta si falta; también está en `ActionSeeder`, que el deploy corre en cada `up`.
