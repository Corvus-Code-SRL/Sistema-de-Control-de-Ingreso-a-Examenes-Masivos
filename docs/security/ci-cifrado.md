# CI cifrado (RNF de CI cifrado)

Decisión del líder (28/11, punto 1.5): el CI se guarda **cifrado de forma reversible** y con una **huella HMAC**
con clave distinta. Nunca en claro.

| Para qué | Cómo | Clave |
|---|---|---|
| Saber si el CI presentado es el registrado (igualdad exacta) | HMAC-SHA-256 → `CiFingerprint` | `SCIEM_CI_HMAC_CLAVE` |
| Mostrar el CI después de una comparación que coincide, y en la Central de Riesgo | AES-256-GCM → `CiCipher` | `SCIEM_CI_CIFRADO_CLAVE` |

- Para comparar se usa **siempre** la huella, nunca el descifrado. No hay búsqueda por prefijos.
- La huella no se marca única: si dos estudiantes registran el mismo CI, se revisa; no se rechaza (punto 1.9).
- Quién puede ver el CI descifrado lo decide cada pantalla (control de ingreso, Central de Riesgo), no este RNF.
  Nunca en reportes, listas ni respuestas de consulta.
- Los campos `ci_cifrado` y `ci_hmac` nunca salen en la bitácora (`sciem.bitacora.campos_ocultos.exactos`).

Este RNF no crea tablas: la tabla de identidad por estudiante y período es de HU-069.

## Formato del CI (`App\Support\Identity\CiNumber`)

| Parte | Regla |
|---|---|
| Número | Solo dígitos. Se conservan los ceros a la izquierda. |
| Complemento | Opcional. Letras y dígitos, en mayúsculas, hasta 2. |
| Total | Número + complemento ≤ 12 caracteres. |
| Forma canónica | `7894561` o `7894561-1B` (con guion, para que `7894561`+`1B` y `78945611`+`B` no se confundan). |

Se quitan los espacios y los guiones sueltos antes de validar. El registro y la puerta normalizan aquí.

## Uso en código

```php
$ci = CiNumber::fromParts($numero, $complemento);         // lanza InvalidCiException
$huella = $fingerprint->of($ci);                            // para guardar en ci_hmac
$cifrado = $cipher->encrypt($ci);                           // para guardar en ci_cifrado
$resultado = $fingerprint->check($guardada, $presentado);   // COINCIDE | NO_COINCIDE | NO_REGISTRADO
$ci = $cipher->decrypt($cifrado);                           // solo si la pantalla puede mostrarlo
```

`CiFingerprint` y `CiCipher` se piden por inyección; reciben las claves por `CiKeyring` desde
`AppServiceProvider` y no leen la configuración.

## Las claves

```bash
php artisan sciem:claves-ci
```

Muestra dos líneas para copiar al `.env` de **ese** entorno. No escribe el `.env`.

- 32 bytes aleatorios cada una, distintas entre sí y distintas de `APP_KEY`. Si no se cumple, `CiKeyring` lanza
  un error claro **al usarlas** (no al arrancar: un entorno sin claves puede seguir listando rutas).
- Cada entorno tiene las suyas. Nunca en git, en el chat ni en un Drive.
- Las pruebas usan claves fijas declaradas en `phpunit.xml`, solo de pruebas.
- **Cambiar una clave invalida los CI guardados.** No se cambia sin un plan del líder.
- Respaldar las claves junto con el respaldo de la base, pero **por separado** del `.dump`.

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
