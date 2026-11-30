# CI cifrado (RNF-08)

Decisión del líder (28/11, punto 1.5): el CI se guarda **cifrado de forma reversible** y con una **huella HMAC**
con clave distinta. Nunca en claro.

| Para qué | Cómo | Clave |
|---|---|---|
| Saber si el CI presentado es el registrado (igualdad exacta) | HMAC-SHA-256 → `CiFingerprint` | `SCIEM_CI_HMAC_CLAVE` |
| Mostrar el CI después de una comparación que coincide, y en la Central de Riesgo | AES-256-GCM → `CiCipher` | `SCIEM_CI_CIFRADO_CLAVE` |

- Para comparar se usa **siempre** la huella, nunca el descifrado. **No hay búsqueda por prefijos del CI**: solo
  coincidencia exacta, porque la huella no conserva el orden ni el prefijo. Lo que sí se busca por prefijo es el
  código SIS y, por texto, el nombre.
- La huella del estudiante no se marca única: si dos estudiantes registran el mismo CI, se revisa; no se rechaza
  (punto 1.9). El índice `idx_estudiante_ci_hmac` es **no único** y solo acelera la comparación.
- Quién puede ver el CI descifrado lo decide cada pantalla (control de ingreso, Central de Riesgo), no este RNF.
  Nunca en reportes, listas ni respuestas de consulta.
- Los campos `ci_cifrado` y `ci_hmac` nunca salen en la bitácora (`sciem.bitacora.campos_ocultos.exactos`).

Este RNF no crea la tabla de identidad por estudiante y período: es de HU-069 (`identidad_estudiante`).

## Qué se guarda hoy y qué ve la pantalla

El CI de un estudiante se usa como contraseña en otras plataformas de la universidad, así que **no se guarda ni
viaja en claro**. Hoy solo existe su huella:

| Tabla | Columna | Notas |
|---|---|---|
| `estudiante` | `ci_hmac char(64)` | Opcional (la nómina no trae CI). Índice no único. |
| `postulante` | `ci_hmac char(64)` | Obligatoria y única, como lo era `ci`. |
| `auxiliar_temporal` | `ci_hmac char(64)` | Obligatoria. Único por examen entre los vigentes. |
| `intento_ingreso` | `ci_hmac_presentado`, `ci_coincide` | Huella de lo que se escribió y resultado. Nunca el texto. |

El CI **solo se verifica en el servidor**: quien controla el ingreso escribe el CI, el backend lo normaliza con
`CiNumber`, calcula la huella y la compara. La respuesta trae `estudiante.ci_estado`
(`COINCIDE`, `NO_COINCIDE`, `NO_REGISTRADO`, `NO_PRESENTADO`); la pantalla muestra el CI que se escribió si
coincide, y "No coincide" si no. Ninguna respuesta, lista, caché de Redis ni log lleva el CI ni su huella.

- Redis (snapshot del control de ingreso) ya no guarda el CI ni `sha1(ci)`.
- HU-037 (ingreso tardío), HU-042 y HU-062 buscan por CI **exacto** comparando huellas; no lo devuelven.
- HU-067: el CI del auxiliar temporal no se muestra en la fila ni en el diálogo de credenciales; solo se guarda la
  huella para impedir dos auxiliares vigentes con el mismo CI en un examen.
- Los códigos SIS administrativos quedan fuera de este RNF.

### Límite de comparaciones y registro

- Cada comparación de CI cuenta contra un tope **por cuenta operadora y examen**
  (`sciem.rate_limits.ci_comparacion`, variable `SCIEM_RATE_CI_COMPARACION`, 120 por minuto por defecto). Al
  excederlo responde 429 con `Retry-After` y se registra `ci.comparaciones_excedidas` (examen y cuenta).
- **No se bloquea al estudiante** tras comparaciones fallidas: en un examen masivo sería un vector de denegación de
  servicio. El estudiante sigue el flujo normal (`CI_NO_COINCIDE`) y el control decide.
- Solo se registra `ci.no_coincide` (examen, cuenta, estudiante, resultado). Nunca el CI ni la huella.
- Las búsquedas por tecla (nombre, prefijo de SIS) no pasan por el tope.

## Formato del CI (`App\Support\Identity\CiNumber`)

| Parte | Regla |
|---|---|
| Número | Solo dígitos. Se conservan los ceros a la izquierda. |
| Complemento | Opcional. Letras y dígitos, en mayúsculas, hasta 2. |
| Total | Número + complemento ≤ 12 caracteres. |
| Forma canónica | `7894561` o `7894561-1B` (con guion, para que `7894561`+`1B` y `78945611`+`B` no se confundan). |

Texto escrito a mano (`CiNumber::fromString`, regla `App\Rules\ValidCi`): el guion separa el complemento; sin
guion, las letras finales lo forman (`7894561B` = `7894561-B`); un complemento que empieza con dígito exige guion.
Se quitan los espacios. Es la única regla de formato del backend; el frontend la repite en `src/lib/ci.ts`.

## Uso en código

```php
$ci = CiNumber::fromString($texto);                         // lanza InvalidCiException
$huella = $fingerprint->ofText($texto);                     // null si el formato no es válido
$cifrado = $cipher->encrypt($ci);                           // HU-069
$resultado = $fingerprint->check($guardada, $presentado);   // COINCIDE | NO_COINCIDE | NO_REGISTRADO
$estado = $matcher->check($examId, $actor, $studentId, $texto);  // con tope y registro
```

`CiFingerprint` y `CiCipher` se piden por inyección; reciben las claves por `CiKeyring` desde
`AppServiceProvider` y no leen la configuración. La huella guardada del estudiante se lee solo desde
`StudentCiRegistry`.

**Integración con HU-069.** `StudentCiRegistry` es el único punto que decide la huella registrada de un estudiante:
lee primero `identidad_estudiante` del período vigente y, si el estudiante no se registró en él, usa
`estudiante.ci_hmac`. Una huella de identidad del período reemplaza a la de `estudiante`; la de otros períodos no
cuenta. Lo usan la comparación de la puerta, `ci_pendiente` del snapshot y de la identificación, y las búsquedas por
CI exacto (HU-037, incidentes). Al registrarse un estudiante, el snapshot de sus exámenes abiertos se actualiza
después de confirmar la transacción (`EntryControlSnapshotService::refreshIdentity`), solo con el indicador
`ci_pendiente`; si Redis falla, el registro no se deshace y se avisa en el log sin datos personales.
HU-069 **no devuelve el CI** en ninguna respuesta, tampoco al reabrir un enlace usado (CA-11).

## Las claves

```bash
php artisan sciem:claves-ci            # genera dos líneas para el .env; no lo escribe
php artisan sciem:verificar-claves-ci  # comprueba que las claves del entorno son utilizables
```

- 32 bytes aleatorios cada una, distintas entre sí y distintas de `APP_KEY`.
- Fuera de `testing`, la aplicación **valida las claves al arrancar** y falla con un mensaje claro si faltan o son
  inválidas. Quedan exentos los comandos que no las necesitan (`sciem:claves-ci`, `sciem:verificar-claves-ci`,
  `key:generate`, `config:*`, `package:discover`, respaldo y restauración; ver
  `sciem.identidad.comandos_sin_claves`).
- Cada entorno tiene las suyas. Nunca en git, en el chat ni en un Drive.
- Las pruebas usan claves fijas declaradas en `phpunit.xml`, solo de pruebas.
- Respaldar las claves junto con el respaldo de la base, pero **por separado** del `.dump`.

### Base de desarrollo compartida

El equipo desarrolla contra una misma base compartida. Como la huella depende de la clave, **todos los
desarrolladores deben usar las mismas claves de desarrollo**, distribuidas en privado por el líder y nunca
commiteadas. Con claves distintas, las huellas de una persona no coinciden con las de otra y todo CI parece
"No coincide". Las claves de desarrollo no se reutilizan en producción.

### Rotación de claves

- **No hay identificador de clave** (`key id`): una huella no dice con qué clave se calculó.
- Una **huella HMAC no se puede rotar sin el CI en texto**. Hoy el texto ya no existe, así que cambiar
  `SCIEM_CI_HMAC_CLAVE` invalida todas las huellas.
- Rotarla solo es posible por una de dos vías: **(a)** descifrar `ci_cifrado` (HU-069) y recalcular la huella, o
  **(b)** pedir el CI de nuevo en un re-registro por período.
- Cambiar `SCIEM_CI_CIFRADO_CLAVE` invalida los CI cifrados. No se cambia ninguna clave sin un plan del líder.

## Despliegue

**Orden obligatorio.** `develop` se despliega automáticamente al fusionarse en `main`.

1. **Antes de fusionar `develop` en `main`**, poner `SCIEM_CI_HMAC_CLAVE` y `SCIEM_CI_CIFRADO_CLAVE` en el `.env`
   del servidor de deploy. Si faltan, la migración `2026_11_29_000001_add_ci_hmac_columns` **aborta** (sin tocar
   datos) y el auto-deploy falla.
2. En el servidor: `php artisan sciem:verificar-claves-ci`. Debe terminar sin error.
3. **Respaldar la base** (`sciem:respaldar` o `pg_dump`) y guardar las claves por separado.
4. Fusionar y desplegar. Cada migración corre en **una sola transacción** (PostgreSQL con la configuración por
   defecto de Laravel; los lotes de 500 son puntos de guardado anidados, no confirmaciones). Un aborto revierte
   todo, incluidos los lotes ya convertidos: la base queda como estaba y no hay nada que limpiar. Tras corregir la
   causa se vuelve a correr y convierte todo desde cero (también es idempotente por si se ejecuta fuera de la
   transacción).
   - `2026_11_29_000001_add_ci_hmac_columns`: agrega columnas y convierte el CI existente por lotes de 500;
     calcula `ci_coincide` histórico. Se detiene si un CI tiene formato inválido (indica el id de fila, nunca el
     CI) o si hay duplicados en `postulante` o entre auxiliares vigentes del mismo examen.
   - `2026_11_29_000002_drop_plain_ci_columns`: aborta si queda CI sin huella; luego borra las columnas en claro.
     **Es irreversible**: `down()` solo recrea columnas vacías.
5. **Vaciar el snapshot de Redis** del control de ingreso: los snapshots anteriores llevan el CI y `sha1(ci)`.
   Se reconstruyen al abrir cada control (`entry-control:*`); si hay exámenes en ingreso, reabrirlos tras vaciar.
6. Hay una ventana breve entre `migrate` y el reemplazo del código en la que el código viejo no encuentra la
   columna `ci`: desplegar en horario sin exámenes en ingreso.

## GD con JPEG (foto de HU-069)

- Docker de desarrollo: `deployment/docker/php/Dockerfile` instala `libjpeg62-turbo-dev` y configura
  `gd --with-jpeg`. Reconstruir: `docker compose -f deployment/docker/docker-compose.dev.yml build app scheduler`.
- Windows (servidor): la extensión `gd` de PHP para Windows trae JPEG; basta `extension=gd` en `php.ini`.
  Verificar `gd_info()` en el servidor real (punto 1.8).
- Comprobar en cualquier máquina:

```bash
php -r "var_dump(function_exists('imagecreatefromjpeg'), function_exists('imagecreatefrompng'));"
```

`tests/Unit/Support/Identity/GdSupportTest.php` falla si falta alguno.
