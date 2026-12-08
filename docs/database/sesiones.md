# Registro de sesiones (RNF-07)

Cada inicio de sesión correcto abre una fila en `sesion`: quién entró, desde qué IP y con qué navegador o
dispositivo (User-Agent). La fila se cierra cuando la sesión termina y **nunca se borra**.

## Tabla `sesion`

| Columna | Qué guarda |
|---|---|
| `id_sesion`, `id_usuario` | PK compuesta (se conserva la del modelo original). |
| `id_token` | Token de Sanctum de la sesión. Queda nulo cuando el token se borra. |
| `ip_direccion` | IP desde la que se inició sesión. |
| `agente` | Navegador o dispositivo (User-Agent), hasta 255 caracteres. |
| `hora_ingreso` | Inicio de la sesión. |
| `hora_salida`, `motivo_salida` | Se llenan juntos al cerrar. |

| `motivo_salida` | Cuándo | Quién firma en la bitácora |
|---|---|---|
| `CIERRE` | La persona pulsa «Cerrar sesión». | La persona. |
| `REVOCADA` | La persona cambia su contraseña (se cierran sus **otras** sesiones). | La persona. |
| `REVOCADA` | La cuenta fue deshabilitada y vuelve a hacer una petición. | El sistema. |
| `REVOCADA` | Una cuenta de auxiliar temporal (HU-067) vence, se desactiva o el docente regenera su contraseña. Se cierran **todas** sus sesiones con la hora real, antes de borrar sus tokens. | La persona dueña de la sesión. |
| `REVOCADA` | El Administrador restablece la contraseña de la cuenta. Se cierran **todas** sus sesiones antes de borrar sus tokens. | La persona dueña de la sesión. |
| `EXPIRADA` | Venció el token (12 horas). Lo cierra la tarea horaria `close-expired-sessions`. | El sistema. |

Todo código que borre tokens de una cuenta debe cerrar antes sus sesiones con `SessionRegistry`
(`close`, `closeOthers` o `closeAll`). Si no, la sesión queda abierta y la tarea horaria la cierra como
`EXPIRADA` con una hora aproximada.

### Hora de salida de una sesión `EXPIRADA`

1. Si el token todavía existe: su vencimiento (creación + `SANCTUM_TOKEN_EXPIRATION` minutos).
2. Si el token ya no existe: la última operación de la sesión en `log` (`log.id_sesion`), sin pasar del
   vencimiento posible del token.
3. Solo como último recurso: `hora_ingreso`.

Cada apertura y cada cierre quedan en `log` con las acciones `INICIO_SESION` y `CIERRE_SESION` (las siembra
`ActionSeeder`).

## Sesión en cada operación de la bitácora

**Forma 2: la sesión va en su propia columna.** `log.id_sesion` (nullable) con una clave foránea compuesta
`(id_sesion, id_usuario)` hacia la PK de `sesion`. `AuditLogService` la llena en cada fila escrita durante
una petición con token propio.

- La FK compuesta asegura que la sesión exista **y** que sea de la misma cuenta que firmó la operación.
- Tareas programadas, seeders y comandos dejan la columna en nulo (la FK no se comprueba con un nulo).
- `nuevo_valor` y `antiguo_valor` no cambian: solo tienen datos del registro.
- El índice parcial `idx_log_sesion` sirve para buscar por sesión.

## Consulta: todo lo que hizo una cuenta, con el dispositivo

```sql
SELECT l.fecha_hora, a.operacion, l.tabla_afectada, s.agente, s.ip_direccion
FROM log l
JOIN accion a ON a.id_accion = l.id_accion
JOIN usuario u ON u.id_usuario = l.id_usuario
LEFT JOIN sesion s ON s.id_sesion = l.id_sesion AND s.id_usuario = l.id_usuario
WHERE u.cod_sis = :cod_sis
ORDER BY l.fecha_hora;
```

## Consulta: todo lo que se hizo desde una sesión

```sql
SELECT l.fecha_hora, a.operacion, l.tabla_afectada, l.antiguo_valor, l.nuevo_valor
FROM log l
JOIN accion a ON a.id_accion = l.id_accion
WHERE l.id_sesion = :id_sesion
ORDER BY l.fecha_hora;
```

## Consulta: sesiones abiertas de una cuenta

```sql
SELECT s.id_sesion, s.ip_direccion, s.agente, s.hora_ingreso
FROM sesion s
JOIN usuario u ON u.id_usuario = s.id_usuario
WHERE u.cod_sis = :cod_sis
  AND s.hora_salida IS NULL
ORDER BY s.hora_ingreso DESC;
```

## Modo sin conexión (IndexedDB), cuando se implemente

- Al sincronizar, cada operación debe enviar la **hora real** en que se hizo, no la de la sincronización.
- Si el token venció mientras no había conexión, hay que volver a iniciar sesión antes de sincronizar: lo
  sincronizado queda en la sesión nueva de ese dispositivo.
- La sesión registrada es la del dispositivo que sincroniza.
- Hay que evitar duplicados si un envío se repite (un identificador por operación).

## Retención

| Dato | Cuánto se guarda | Qué pasa después |
|---|---|---|
| Fila de `sesion` (cuenta, horas de ingreso y salida, motivo) | Siempre. | Nunca se borra: `log.id_sesion` la referencia y la bitácora no se borra. |
| `ip_direccion` | 12 meses desde `hora_ingreso` (la gestión en curso y la anterior). | Se anonimiza: se conserva solo la red (`/24` en IPv4, `/48` en IPv6). |
| `agente` (User-Agent) | 12 meses desde `hora_ingreso`. | Se borra (`NULL`). |
| IP y User-Agent dentro de `log.nuevo_valor` (`INICIO_SESION`) | 12 meses desde `log.fecha_hora`. | Se anonimizan igual que en `sesion`. |

El plazo cubre los reclamos y las revisiones de una gestión y de la siguiente. Pasado ese plazo, saber qué
cuenta hizo cada operación y cuándo sigue siendo posible; desde qué equipo exacto, no.

La anonimización la ejecuta el administrador de la base al cerrar cada gestión, **después de un respaldo**
(ver la guía de respaldos):

```sql
UPDATE public.sesion
SET ip_direccion = network(set_masklen(ip_direccion, CASE WHEN family(ip_direccion) = 4 THEN 24 ELSE 48 END)),
    agente = NULL
WHERE hora_ingreso < now() - interval '12 months'
  AND (agente IS NOT NULL OR masklen(ip_direccion) = CASE WHEN family(ip_direccion) = 4 THEN 32 ELSE 128 END);

UPDATE public.log
SET nuevo_valor = nuevo_valor
        || jsonb_build_object(
            'ip_direccion',
            host(network(set_masklen(
                (nuevo_valor ->> 'ip_direccion')::inet,
                CASE WHEN family((nuevo_valor ->> 'ip_direccion')::inet) = 4 THEN 24 ELSE 48 END
            ))),
            'agente', NULL
        )
WHERE tabla_afectada = 'sesion'
  AND id_accion = (SELECT id_accion FROM public.accion WHERE operacion = 'INICIO_SESION')
  AND fecha_hora < now() - interval '12 months'
  AND nuevo_valor ? 'ip_direccion';
```
