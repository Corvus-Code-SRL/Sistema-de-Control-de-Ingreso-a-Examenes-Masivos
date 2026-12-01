# Solicitar registro previo (HU-070)

El docente pide que se envíe el enlace de registro de identidad (HU-069) a los estudiantes de una nómina
suya. Confirmar solo deja los enlaces **en cola** y responde al instante; los correos los envía el
planificador por lotes.

Todo es **por período** (el del grupo): el CI y la foto se registran una vez por período académico, y cada
estudiante tiene a lo sumo un enlace abierto por período. Un registro de un período anterior no cuenta.

Vista: `/registro-previo` (menú › 03 Grupos académicos y nóminas › Solicitar registro previo). Usa la
capacidad `grupos.gestionar` (la misma de cargar nómina): no agrega un permiso nuevo.

## Rutas (docente, con sesión)

### `GET /api/registro-previo/grupos`

Grupos activos del docente en el período vigente: `{"data":[{"id_grupo":11,"label":"Cálculo I · G2","num_grupo":"2"}]}`.

### `GET /api/grupos/{id_grupo}/registro-identidad`

Resumen de la nómina. **No** devuelve CI, huellas, fotos, tokens ni enlaces.

```json
{
  "data": {
    "id_grupo": 11,
    "periodo": "2/2026",
    "vigencia_dias": 7,
    "totales": {
      "nomina": 38, "REGISTRADO": 21, "ENLACE_VIGENTE": 9, "EN_COLA": 0,
      "PENDIENTE": 6, "ERROR_ENVIO": 2, "REQUIERE_REVISION": 0,
      "a_enviar": 6, "a_reintentar": 2
    },
    "estudiantes": [
      {
        "id_estudiante": 501, "cod_sis": "202210443", "nombre_completo": "Álvarez Rojas, Camila",
        "correo_destino": "202210443@est.umss.edu", "estado": "PENDIENTE",
        "registrado_en": null, "fecha_envio": "2026-11-19T14:00:00+00:00", "vence_en": "2026-11-26T14:00:00+00:00",
        "enlace_vencido": true, "solicitado_por_otro": false
      }
    ]
  }
}
```

| Estado | Significado |
|---|---|
| `REGISTRADO` | Ya registró su CI y su foto **en el período del grupo** (tiene un enlace `USADO` en ese período). |
| `ENLACE_VIGENTE` | Tiene un enlace enviado y sin vencer (lo haya pedido este docente u otro). |
| `EN_COLA` | Su enlace sale en los próximos minutos. |
| `PENDIENTE` | Nunca se le envió, o su enlace venció sin registrarse (CA-7). |
| `ERROR_ENVIO` | El servidor de correo rechazó el envío. |
| `REQUIERE_REVISION` | El envío se cortó y no se sabe si el correo salió. |

403 `No tiene permiso sobre esta nómina.` si el grupo no es del docente (o no existe). 422 si el grupo no
está activo o no es del período vigente.

### `POST /api/grupos/{id_grupo}/registro-identidad/enlaces`

Sin cuerpo. Responde 201:

```json
{ "data": { "encolados": 6, "reintentos": 2, "omitidos_registrados": 21, "omitidos_vigentes": 9, "ya_en_cola": 0 },
  "mensaje": "8 enlaces en cola." }
```

- Pendientes → enlace nuevo en `PENDIENTE_ENVIO`. Si tenía uno vencido, ese queda `VENCIDO`.
- Con error o en revisión → el anterior queda `REVOCADO` y se encola uno nuevo (reenvío explícito).
- Registrados, con enlace vigente o ya en cola → se omiten.
- Si dos docentes lo piden a la vez para el mismo estudiante, el índice único parcial deja **un** enlace
  abierto y el otro se cuenta como omitido (CA-5).
- 422 `No hay estudiantes pendientes de enlace en esta nómina.` si no hay a quién enviar.
- Bitácora: `CREAR` sobre `enlace_registro_identidad` con los totales; sin datos de estudiantes.
- No toca `examen_estudiante`: no registrarse no cambia la habilitación (CA-9).

## Envío (planificador)

Tarea `send-identity-links`, cada minuto (`IdentityLinkDispatchService::dispatchBatch`):

1. Los enlaces con token que llevan más de `SCIEM_IDENTIDAD_MAIL_REVISION_MINUTOS` (10) sin terminar pasan a
   `REQUIERE_REVISION`.
2. Toma hasta `SCIEM_IDENTIDAD_MAIL_POR_MINUTO` (3) enlaces en cola, sin pasar `SCIEM_IDENTIDAD_MAIL_POR_DIA`
   (200, día de La Paz).
3. A cada uno: genera el token (guarda solo su SHA-256), fija `vence_en` = ahora + 7 días y manda el correo
   a `correo_institucional` o a `cod_sis@SCIEM_IDENTIDAD_DOMINIO_CORREO`.
4. Aceptado por el servidor de correo → `ENVIADO`. Rechazado → `ERROR_ENVIO`. «Enviado» no significa leído.

El enlace del correo es `SCIEM_FRONTEND_URL/registro-identidad/<token>`: la página la agrega HU-069. El token no
se escribe en ningún log.

## Antes de desplegar

Sin esto, los enlaces se encolan pero ninguno llega al estudiante:

1. **`MAIL_*` reales.** `backend/.env.example` apunta a `mailhog` (`MAIL_HOST=mailhog`, `MAIL_PORT=1025`): con esa
   configuración fuera de desarrollo, todo envío termina en `ERROR_ENVIO`. Configure el servidor de correo real
   (vea la sección siguiente) y verifique con un grupo de prueba antes de abrir la función a los docentes.
2. **`SCIEM_FRONTEND_URL`.** Debe ser la dirección pública del frontend, sin barra final. El valor por defecto
   (`http://localhost:5173`) deja enlaces que el estudiante no puede abrir.
3. **El planificador debe estar corriendo.** El envío lo hace la tarea `send-identity-links`; sin
   `php artisan schedule:run` cada minuto (o `schedule:work`), los enlaces se quedan en `PENDIENTE_ENVIO`.
4. **Límite conocido: correo de respaldo.** Si el estudiante no tiene un correo institucional válido, el enlace
   se envía a `cod_sis@est.umss.edu` (`SCIEM_IDENTIDAD_DOMINIO_CORREO`). No se verifica que esa casilla exista ni
   que el estudiante la use: puede no recibir el enlace. La pantalla muestra el correo de destino para que el
   docente lo detecte.

## Correo con Gmail

En el `.env` **del servidor** (nunca en git ni en el chat):

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=cuenta.dedicada@gmail.com
MAIL_PASSWORD=<contraseña de aplicación de 16 caracteres>
MAIL_FROM_ADDRESS=cuenta.dedicada@gmail.com
MAIL_FROM_NAME="SCIEM"
SCIEM_FRONTEND_URL=https://<dirección pública del frontend>
```

- Use una cuenta de Gmail **dedicada** con verificación en dos pasos y una **contraseña de aplicación**; nunca
  la contraseña normal de la cuenta.
- Para la demo o para probar sin enviar: `MAIL_MAILER=log`. El correo queda en `storage/logs/laravel.log`
  **con el enlace**: úselo solo con datos ficticios y borre ese log después.
- Las pruebas automáticas usan `Mail::fake()`: no envían nada.
- El planificador se corre con `php artisan schedule:work` (desarrollo) o una tarea programada de Windows que
  ejecute `php artisan schedule:run` cada minuto (servidor). Nunca con el `.env` compartido.

## Consultas para pgAdmin (sin JOIN)

Estado de los enlaces de un grupo:

```sql
SELECT estado, count(*)
FROM public.enlace_registro_identidad
WHERE id_grupo = 11
GROUP BY estado
ORDER BY estado;
```

Correos enviados hoy (tope diario):

```sql
SELECT count(*)
FROM public.enlace_registro_identidad
WHERE fecha_envio >= date_trunc('day', now() AT TIME ZONE 'America/La_Paz') AT TIME ZONE 'America/La_Paz';
```

Enlaces que esperan revisión:

```sql
SELECT id_enlace, id_estudiante, fecha_envio
FROM public.enlace_registro_identidad
WHERE estado = 'REQUIERE_REVISION'
ORDER BY fecha_envio;
```
