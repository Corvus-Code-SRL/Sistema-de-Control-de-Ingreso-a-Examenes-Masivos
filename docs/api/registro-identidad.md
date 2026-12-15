# Registro de identidad estudiantil (HU-069)

El estudiante no tiene cuenta. Recibe por correo (HU-070) un enlace personal `/registro-identidad/{token}` que
vale 7 días desde su envío y sirve una sola vez. Con él confirma su nombre y su SIS y registra su CI y una foto
de su rostro **para el período del grupo**: el CI y la foto se registran una vez por período académico.

Flujo en tres pasos (CA-4 a CA-10): llenar → **Continuar** (valida y muestra la verificación con SIS, nombre, CI y
foto) → **Confirmar y enviar** (único paso que guarda) → «Registro recibido», en solo lectura.

Son las únicas rutas públicas de la API además del login. El token es el permiso.

## Antes de desplegar

1. **Disco persistente para las fotos.** `storage/app/identidad` (disco privado `local`) debe estar en un volumen
   persistente. Si el contenedor o la carpeta se recrean sin volumen, las fotos se pierden y `identidad_estudiante`
   queda apuntando a archivos que ya no existen.
2. **GD con soporte JPEG** en el servidor. La foto se recodifica a JPEG con GD; sin él el envío falla. Cómo
   instalarlo y comprobarlo: sección «GD con JPEG» de `docs/security/ci-cifrado.md`.
3. **Claves del CI** (`SCIEM_CI_HMAC_CLAVE` y `SCIEM_CI_CIFRADO_CLAVE`) puestas en el `.env` del servidor antes de
   fusionar: `docs/security/ci-cifrado.md`. La aplicación no arranca sin ellas fuera de pruebas.
4. **`down()` no borra las fotos.** Eliminar la tabla `identidad_estudiante` no borra los archivos:
   los archivos de `storage/app/identidad` quedan en el disco; hay que borrarlos a mano si corresponde.
5. Límites de las rutas públicas (`SCIEM_RATE_IDENTIDAD_IP`, `SCIEM_RATE_IDENTIDAD_TOKEN`), revisados para el
   campus, y el correo de HU-070 configurado (el enlace sale de ahí).

## Seguridad

- Token de 32 bytes aleatorios (43 caracteres base64 URL-safe); la base guarda solo su SHA-256 (HU-070).
- El token va en el **cuerpo**, no en la URL de la API, para que no quede en los registros de acceso.
- `throttle:identity`: `SCIEM_RATE_IDENTIDAD_IP` (120/min por IP, alto por el NAT del campus) y
  `SCIEM_RATE_IDENTIDAD_TOKEN` (10/min por token).
- Cabeceras: `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff`.
- El CI se guarda **cifrado y con huella HMAC** en `identidad_estudiante` (ver `docs/security/ci-cifrado.md`).
  Nunca en claro, y **ninguna respuesta de esta HU lo devuelve**, ni tampoco su huella ni el texto cifrado.
  `estudiante.ci_hmac` no se toca: el control de ingreso lee la huella del período desde `identidad_estudiante`
  (`StudentCiRegistry`).
- La foto se revisa por su contenido real, se recodifica a JPEG sin metadatos (800 × 1000 y 320 × 400) y se
  guarda en el disco privado `local` (`storage/app/identidad/fotos/<año>/<aleatorio>.jpg`).
- El estudiante y el período salen del enlace guardado; lo que mande el navegador no se usa.
- El navegador quita el token de la barra de direcciones (`history.replaceState`) en cuanto lo lee; lo conserva en
  memoria para sus peticiones. Si la página se recarga (o se abre `/registro-identidad` sin token), no redirige al
  login: muestra en la misma página, sin datos, «Falta el enlace de registro. Abra de nuevo el enlace que recibió
  en su correo institucional.». Un token mal formado o que el servidor no reconoce (404) sí lleva al login.

## CA-11: volver a abrir un enlace usado

Decisión: al reabrir un enlace ya usado **nunca se devuelve el CI**, ni su huella, ni la foto. Solo se informa que
el registro ya se envió y cuándo (`fecha_envio`, la fecha de uso del enlace). La razón es la regla de RNF-08
(`docs/security/ci-cifrado.md`): el CI de un estudiante se usa como contraseña en otras plataformas de la
universidad, así que se guarda para **verificarlo**, no para mostrarlo; solo se compara por huella en la puerta.

Reemplaza a la opción `SCIEM_IDENTIDAD_MOSTRAR_REGISTRO`, que se eliminó junto con el endpoint de la miniatura y
el código que descifraba el CI para esta pantalla. La pantalla de «Registro recibido» sí muestra lo que el
estudiante acaba de escribir, pero sale de la memoria de su navegador, no del servidor.

En un período nuevo recibe un enlace nuevo (HU-070) y el formulario aparece vacío.

## `POST /api/registro-identidad/consultar`

`{ "token": "…" }`. Abre el enlace. **No lo gasta.**

| Respuesta | Cuándo | Cuerpo |
|---|---|---|
| 200 | Vigente | `{"data":{"estado":"VIGENTE","estudiante":{"nombre_completo":"…","cod_sis":"202210443"},"periodo":"2/2026","vence_en":"…"}}` |
| 200 | Ya usado | `{"data":{"estado":"USADO","fecha_envio":"2026-11-28T18:05:00+00:00"}}`: nada más |
| 200 | Vencido, revocado, con error o en revisión | `{"data":{"estado":"VENCIDO"}}` |
| 404 | No existe, mal formado o todavía en cola | `{"message":"El enlace no es válido.","estado":"NO_ENCONTRADO"}` → el frontend lleva al login |

## `POST /api/registro-identidad`

`multipart/form-data`:

| Campo | Regla | Mensaje |
|---|---|---|
| `token` | obligatorio | |
| `confirmacion` | aceptado | Confirme que los datos son suyos. |
| `ci_numero` | obligatorio, solo dígitos | Ingrese su número de CI. · El número de CI solo lleva dígitos. |
| `ci_complemento` | opcional, letras o números, hasta 2 | El complemento solo lleva letras o números (hasta 2). |
| número + complemento | ≤ 12 | El CI no puede tener más de 12 caracteres. |
| `foto` | JPG o PNG reales, ≤ 9 MB, ≥ 240 × 300 y ≤ 20 megapíxeles. Se guarda derecha según su orientación EXIF y sin metadatos | Falta la fotografía. · Formato no permitido. Use JPG o PNG. · La foto supera 9 MB. · La foto es muy pequeña… · La foto tiene demasiada resolución (máximo 20 MP). Tómela en el modo normal de la cámara. |

| Respuesta | Cuándo |
|---|---|
| 201 `{"data":{"estado":"REGISTRADO"},"mensaje":"Registro recibido."}` | Guardado |
| 200 `{"data":{"estado":"YA_COMPLETADO"},"mensaje":"Registro ya completado."}` | El enlace ya se había usado (reintento) |
| 404 | Token inválido |
| 410 `{"message":"El enlace ya venció.","estado":"VENCIDO"}` | Venció o se revocó, aunque el formulario se haya abierto antes |
| 422 | Validación |

Todo en una transacción: la fila de `identidad_estudiante` y el enlace en `USADO`. Si algo falla no queda nada,
las fotos se borran y el enlace sigue vigente (CA-12). Dos envíos simultáneos: uno registra y el otro responde
`YA_COMPLETADO`.

## Bitácora

`CREAR` sobre `identidad_estudiante`, firmada por el docente que pidió el enlace, con
`origen: "ENLACE_ESTUDIANTE"`, `id_enlace` e `id_gestion_periodo`. Nunca el CI, la huella ni las rutas.

## Consultas para pgAdmin (sin JOIN)

Registros de un período:

```sql
SELECT id_estudiante, fecha_envio
FROM public.identidad_estudiante
WHERE id_gestion_periodo = (SELECT id_gestion_periodo FROM public.gestion_periodo WHERE vigente)
ORDER BY fecha_envio DESC;
```

Mismo CI en dos estudiantes del período (para revisar, no se rechaza):

```sql
SELECT id_estudiante, ci_hmac
FROM public.identidad_estudiante
WHERE id_gestion_periodo = (SELECT id_gestion_periodo FROM public.gestion_periodo WHERE vigente)
  AND ci_hmac IN (
      SELECT ci_hmac FROM public.identidad_estudiante
      WHERE id_gestion_periodo = (SELECT id_gestion_periodo FROM public.gestion_periodo WHERE vigente)
      GROUP BY ci_hmac HAVING count(*) > 1
  )
ORDER BY ci_hmac;
```
