# SCIEM: despliegue automatizado con Docker Compose

Ambos perfiles usan una imagen con React compilado, Laravel/PHP 8.0.30 y Apache. La configuración autónoma está en `release/v1.0.0` y la institucional de Webtis en `origin/main`.

## Perfiles de despliegue

| Perfil | Servidor PostgreSQL | Cliente de respaldo y restauración | Inicialización |
| --- | --- | --- | --- |
| Autónomo (`release/v1.0.0`) | Servicio `postgres` del Compose. La plantilla fija PostgreSQL 15.0. | El Dockerfile incorpora `pg_dump` y `pg_restore` 15.0. | Tras los healthchecks de PostgreSQL y Redis, se ejecutan `app-init` y `db-finalize`. Si ambos terminan correctamente, Compose puede iniciar `web` y `scheduler`. |
| Institucional Webtis (`origin/main`) | Servidor PostgreSQL externo. El equipo informó la versión 18.6. | El Dockerfile instala el cliente de la familia 18 desde PGDG mediante `PG_CLIENT_MAJOR=18`. | Tras el healthcheck de `corvus-redis`, se ejecuta `corvus-init`. `corvus-web` y `corvus-scheduler` dependen de que termine correctamente. |

Para Webtis, la versión 18.6 es un dato comunicado por el equipo. El Dockerfile de esa rama permite comprobar la familia del cliente incluido en la imagen. Infraestructura debe confirmar la versión del servidor y la de los binarios efectivos antes del despliegue.

## Perfil institucional Webtis

La conexión PostgreSQL se toma de la configuración privada del entorno institucional. Compose administra Redis y los servicios de la aplicación. La preparación de la base y de sus permisos corresponde a infraestructura.

1. `corvus-init` verifica las claves del CI y consulta el estado de la base. Si está vacía, omite el respaldo. Si contiene tablas, intenta ejecutar `sciem:respaldar`.
2. Aplica `migrate --force` y después `db:seed --force`. A continuación ejecuta el alta del administrador inicial, intenta limpiar los snapshots de ingreso en Redis y muestra el estado de las migraciones.
3. Compose habilita el arranque de `corvus-web` y `corvus-scheduler` cuando `corvus-init` termina correctamente.

**Cada actualización exige reconstruir la imagen** (`docker compose ... up --build -d` o el equivalente de la plataforma). Sin reconstruir, Compose reutiliza la imagen local anterior (`pull_policy: never` en `corvus-web` y `corvus-scheduler` impide además descargar otra) y se despliega la versión vieja.

Si falla `sciem:respaldar`, el script de `origin/main` emite un aviso y continúa con las migraciones. Un error al consultar el estado de la base detiene la inicialización. El éxito de `corvus-init` por sí solo no acredita un respaldo recuperable. Antes de autorizar una actualización con datos existentes, confirme con infraestructura que dispone de un respaldo verificado.

## Perfil autónomo

Las instrucciones y los comandos siguientes corresponden al Compose de `release/v1.0.0`. En este perfil, Docker ejecuta PostgreSQL y Redis junto con la aplicación y el planificador.

## Archivos y responsabilidad

| Archivo | Función |
| --- | --- |
| `.dockerignore` en la raíz del repositorio | Excluye `.env`, dependencias y datos locales del build. |
| `deployment/docker/apache/Dockerfile` | Compila frontend con Node 22.23.2/npm 10.9.8; instala backend con Composer 2.9.6 y PHP 8.0.30; incorpora Apache 2.4.62, phpredis 6.0.2 y cliente PostgreSQL 15.0. |
| `deployment/docker/apache/sciem.conf` | Sirve React en `/` y Laravel en `/api`, conservando `Authorization`. Marca `/assets/*` como inmutable (un año), `index.html` como `no-cache` y responde 404 real a un archivo inexistente de `/assets/`; las rutas de la aplicación (por ejemplo `/registro-identidad/:token`) siguen cayendo en `index.html`. |
| `deployment/docker/apache/php-production.ini` | Configura errores, subida de archivos y OPcache. |
| `deployment/docker/apache/mpm-prefork.conf` | Limita Apache a 30 procesos en paralelo, por debajo de `max_connections` (100) de PostgreSQL. |
| `deployment/docker/postgres/init/01-sciem.sh` | Al crear un volumen PostgreSQL vacío, crea `pgcrypto`, el rol `sciem_app` y sus permisos iniciales. |
| `deployment/docker/scripts/entrypoint.sh` | Prepara directorios y ejecuta `config:cache`, `route:cache` y `view:cache` en cada contenedor Laravel. |
| `deployment/docker/scripts/init-app.sh` | Pasos de cada despliegue, en orden: verifica las claves del CI, respalda, migra, ejecuta los seeders normales, crea el primer administrador humano y limpia el control de ingreso en Redis. Ver «Qué hace cada despliegue». |
| `deployment/docker/scripts/db-state.php` | Dice si la base está vacía (primera instalación) o ya tiene datos, para decidir si hay algo que respaldar antes de migrar. |
| `deployment/docker/scripts/bootstrap-admin.php` | Alta inicial no interactiva desde variables; usa `UserService` y omite el alta si ya hay administrador humano activo. |
| `deployment/docker/scripts/finalize-db.sh` | Revoca `CREATE` sobre la base después de las migraciones. |
| `docker-compose.yml` | Ordena infraestructura, inicialización y servicios permanentes. |
| `.env.example` | Plantilla pública del **único** `.env` privado de despliegue. |
| `.gitattributes` en la raíz del repositorio | Fuerza fin de línea LF en los scripts, el Dockerfile y la configuración, aunque el repositorio se clone en Windows. |

La configuración de desarrollo `docker-compose.dev.yml` no cambia. El build de producción usa el `.dockerignore` de la **raíz**, porque su contexto es la raíz del repositorio. `backend/.env` queda para desarrollo y no se copia en la imagen.

## Primera instalación, en una base vacía

1. Instalar Docker Engine y Docker Compose con soporte de **contenedores Linux**: todas las imágenes (PHP, PostgreSQL, Redis) son Linux. En Linux funciona directo; en Windows Server hace falta WSL 2 o una máquina virtual Linux (Docker Desktop no está pensado para Windows Server). Confirmarlo con infraestructura antes del deploy. Preparar dominio, TLS y proxy inverso. El ejemplo publica Apache solo en `127.0.0.1:18080`, por lo que supone un proxy en el mismo host; sin proxy, ver «Red, proxy y límites».
   Si el repositorio se clonó en Windows, comprobar que los scripts tienen fin de línea LF: `git ls-files --eol deployment/docker/scripts deployment/docker/postgres/init` debe mostrar `w/lf` en todos. Con `w/crlf`, los scripts no arrancan dentro del contenedor; volver a clonar el repositorio después de integrar `.gitattributes`.
2. Desde la raíz del repositorio, crear `.env` copiando `.env.example`, completar todas las variables y protegerlo con `chmod 600 .env`. **No subir `.env` a Git.**
3. Usar contraseñas diferentes para `POSTGRES_PASSWORD`, `DB_PASSWORD` y `BOOTSTRAP_ADMIN_PASSWORD`. Reemplazar todos los marcadores de ejemplo. `BOOTSTRAP_ADMIN_CODE` debe ser el código real de la persona autorizada, no una cuenta de prueba. Para HU-069/RNF-08, configurar `SCIEM_CI_HMAC_CLAVE` y `SCIEM_CI_CIFRADO_CLAVE` con claves propias de producción. Para HU-070, configurar `MAIL_*` con el SMTP real y `SCIEM_FRONTEND_URL` con la URL pública del frontend; con `MAIL_MAILER=log` no se envían correos. Dejar `SESSION_SECURE_COOKIE=true` (ver «Cookie de sesión y HTTPS»), y revisar «Frontend, API y CORS» antes de definir las URL. El resto de variables `SCIEM_*` del `.env.example` trae los valores por defecto del sistema.
4. Generar `APP_KEY` una sola vez y guardarla fuera del servidor junto con los respaldos. Si hay PHP local: `php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'`.
5. Para simulación local: `APP_URL=http://localhost:18080`, `VITE_API_URL=/api` y **`SESSION_SECURE_COOKIE=false`**, porque la prueba usa HTTP (ver «Cookie de sesión y HTTPS»); para abrirla desde otro equipo de la red, ver «Prueba local por HTTP en red». En el servidor completar las URL finales **antes de construir**; Vite incorpora `VITE_API_URL` al JavaScript. Los intervalos de consulta y el correo de soporte (`VITE_ATTENDANCE_POLL_INTERVAL_MS`, `VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS`, `VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS`, `VITE_SUPPORT_EMAIL`) se incorporan igual: cambiarlos exige reconstruir la imagen con `up --build`. `VITE_PUBLIC_APP_URL` es opcional y docker-compose no la pasa al build: el mensaje que el docente comparte con un auxiliar temporal usa por defecto el origen de la página, que en producción ya es el correcto porque frontend y API comparten origen.
6. Validar sin imprimir secretos y ejecutar el despliegue:

```bash
docker compose --env-file .env \
  -f docker-compose.yml -p sciem-prod config --quiet

docker compose --env-file .env \
  -f docker-compose.yml -p sciem-prod up --build -d
```

`postgres` y `redis` deben pasar sus healthchecks. PostgreSQL ejecuta `01-sciem.sh` solo cuando `pg_data` está vacío. `app-init` espera a ambos y ejecuta los pasos de «Qué hace cada despliegue»: verifica las claves del CI, respalda (se omite en la primera instalación), aplica las migraciones y seeders normales, crea el administrador inicial si aún no existe y limpia el control de ingreso en Redis. `db-finalize` espera a `app-init`, revoca el permiso temporal y termina. Solo después arrancan `web` y `scheduler`. Si falla un paso obligatorio o `db-finalize` termina con error, Compose no inicia `web` ni `scheduler`.

Verificar:

```bash
docker compose --env-file .env \
  -f docker-compose.yml -p sciem-prod ps -a

docker compose --env-file .env \
  -f docker-compose.yml -p sciem-prod logs --tail=80 app-init db-finalize web scheduler

curl -I http://localhost:18080/
```

`app-init` y `db-finalize` deben figurar como `Exited (0)`, `web` y `scheduler` como activos. El login con un cuerpo vacío debe devolver JSON de validación (HTTP 422), no HTML. Iniciar sesión con el administrador inicial, cambiar su contraseña temporal, verificar permisos, una ruta interna de React, API, archivos y scheduler.

Comprobar el soporte de imagen que requiere HU-069 y la tarea programada que requiere HU-067/HU-070:

```bash
docker compose --env-file .env -f docker-compose.yml -p sciem-prod exec web \
  php -r 'var_dump(gd_info()["JPEG Support"] ?? false);'
docker compose --env-file .env -f docker-compose.yml -p sciem-prod ps scheduler
```

El primer comando debe mostrar `bool(true)`. `scheduler` debe seguir activo; en este Compose ejecuta `schedule:work`, que atiende las tareas programadas cada minuto. El volumen `app_storage` conserva las fotos bajo `storage/app/identidad`.

**Después del primer inicio de sesión:** retirar `BOOTSTRAP_ADMIN_PASSWORD` del `.env` privado. El bootstrap detecta que ya existe un administrador humano y no exige esa variable en arranques posteriores. Recrear `app-init` si cambia el `.env`; no usar solo `restart`. El contenedor temporal terminado conserva su antiguo entorno hasta que se elimine o recree, por lo que debe retirarse después de la rotación. No se imprime la contraseña en logs.

## Frontend, API y CORS

El dominio final lo confirma infraestructura. No se necesita cambiar el código por cada nombre de subdominio: las URL se ponen en el `.env`. `VITE_API_URL` se incorpora al frontend durante el build; las variables `SCIEM_*` las lee Laravel al arrancar y se guardan en su caché de configuración.

### Frontend y API en el mismo origen (recomendado)

Por ejemplo, el proxy publica `https://sciem.grupo.umss.bo` y reenvía todo a Apache. Apache entrega la SPA en `/` y la API en `/api`:

```dotenv
APP_URL=https://sciem.grupo.umss.bo
SCIEM_FRONTEND_URL=https://sciem.grupo.umss.bo
VITE_API_URL=/api
SESSION_SECURE_COOKIE=true
SCIEM_CORS_CREDENCIALES=false
```

En este diseño no se necesita CORS para las llamadas del navegador, porque frontend y API comparten origen. La lista `SCIEM_CORS_ORIGENES` se puede dejar comentada.

### Frontend y API en subdominios distintos

Solo si infraestructura asigna, por ejemplo, `https://sciem.grupo.umss.bo` para el frontend y `https://api.grupo.umss.bo` para la API, configurar:

```dotenv
APP_URL=https://api.grupo.umss.bo
SCIEM_FRONTEND_URL=https://sciem.grupo.umss.bo
VITE_API_URL=https://api.grupo.umss.bo/api
SCIEM_CORS_ORIGENES=https://sciem.grupo.umss.bo
SCIEM_CORS_CREDENCIALES=true
SESSION_SECURE_COOKIE=true
```

Reemplazar ambos ejemplos por los subdominios reales, sin rutas ni barra final en `SCIEM_FRONTEND_URL` y `SCIEM_CORS_ORIGENES`. `SCIEM_CORS_ORIGENES` enumera **orígenes del frontend** autorizados, separados por coma si hubiera más de uno; no es la URL de la API. Si se omite, el código usa `SCIEM_FRONTEND_URL`, que en este diseño ya es el origen del frontend; aun así conviene dejarla explícita. Nunca poner `*`: la aplicación falla al arrancar a propósito, porque nunca se admite cualquier origen, y menos con credenciales. La cookie es solo del host de la API (no lleva atributo `Domain`) y solo se envía a rutas bajo `/api`; el navegador la incluye en llamadas al host API porque el frontend usa credenciales. `SameSite=Strict` permite subdominios HTTPS que comparten el mismo dominio registrable; no sirve si frontend y API están en sitios registrables diferentes.

El proxy del host API debe reenviar `Host` y `X-Forwarded-Proto: https`. TLS debe estar activo en ambos subdominios. Si los nombres de frontend/API cambian, actualizar el `.env`; cualquier cambio en `VITE_API_URL` exige reconstruir el frontend con `docker compose ... up --build -d`. El frontend envía `X-Requested-With` en cada petición, por lo que entre orígenes distintos cada llamada lleva un preflight (`OPTIONS`); `SCIEM_CORS_MAX_AGE` (600 segundos por defecto) indica cuánto tiempo el navegador reutiliza ese resultado. Cambios de `SCIEM_FRONTEND_URL`, `SCIEM_CORS_ORIGENES`, `SCIEM_CORS_CREDENCIALES` o `SCIEM_CORS_MAX_AGE` requieren recrear los contenedores Laravel para que regeneren su caché (`docker compose ... up -d`).

### Prueba local por HTTP en red

Para abrir la prueba desde otro equipo de la red local (por ejemplo `http://192.168.100.107:8080`), con frontend y API en el mismo origen, reemplazar en el `.env` las variables del mismo nombre y cambiar la IP por la del equipo que ejecuta Docker:

```dotenv
WEB_BIND_IP=0.0.0.0
WEB_PORT=8080
APP_URL=http://192.168.100.107:8080
SCIEM_FRONTEND_URL=http://192.168.100.107:8080
SCIEM_CORS_ORIGENES=http://192.168.100.107:8080
VITE_API_URL=/api
SESSION_SECURE_COOKIE=false
SCIEM_CORS_CREDENCIALES=false
```

- **`SESSION_SECURE_COOKIE=false` es solo para esta prueba por HTTP.** Con `true` el navegador descarta la cookie y no se puede iniciar sesión; en el servidor real siempre `true` (ver «Cookie de sesión y HTTPS»).
- `WEB_BIND_IP=0.0.0.0` publica Apache en todas las interfaces del equipo: usarlo solo en una red de pruebas. En el servidor se mantiene `127.0.0.1` detrás del proxy.
- Como la API comparte origen con la página (`VITE_API_URL=/api`), el navegador no usa CORS; `SCIEM_CORS_ORIGENES` solo se declara por claridad y `SCIEM_CORS_CREDENCIALES` queda en `false`.
- Dejar `SCIEM_PROXIES_CONFIABLES` vacío: el acceso es directo, sin proxy.
- Cambiar `VITE_API_URL` exige reconstruir (`docker compose ... up --build -d`); el resto de cambios, recrear los contenedores (`docker compose ... up -d`).

## Cookie de sesión y HTTPS

El token de sesión viaja en una cookie `HttpOnly` con `SameSite=Strict`. La variable **`SESSION_SECURE_COOKIE`** decide si además lleva el atributo `Secure` (el navegador solo la envía por HTTPS):

| Entorno | Valor | Motivo |
| --- | --- | --- |
| Servidor con HTTPS (producción) | `true` (valor de `.env.example`) | Sin `Secure`, el token podría viajar en claro si alguna vez se llega por HTTP. |
| Prueba local por HTTP (`http://localhost:18080` o `http://<IP-del-equipo>:8080`) | `false`, **solo en esa prueba** | Con `true` el navegador descarta la cookie por HTTP y no se puede iniciar sesión. |

Nunca dejar `false` en el servidor real. Tras cambiarla, recrear los contenedores (`up -d`) para que `config:cache` la tome. Para comprobarla sin iniciar sesión: `docker compose ... exec -u www-data web php -r 'chdir("/var/www/sciem/backend"); require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); var_dump(config("sciem.sesion_cookie.secure"));'` debe mostrar `bool(true)`. El proxy inverso debe enviar `X-Forwarded-Proto: https` (ver «Red, proxy y límites»).

## Qué hace cada despliegue (`app-init`)

`up --build -d` recrea el servicio temporal `app-init`, que ejecuta `deployment/docker/scripts/init-app.sh`. Los pasos, **en este orden**:

| Paso | Comando | Si falla |
| --- | --- | --- |
| 1 | `php artisan sciem:verificar-claves-ci` | **Aborta.** Faltan o son inválidas las claves del CI (`SCIEM_CI_HMAC_CLAVE`, `SCIEM_CI_CIFRADO_CLAVE`). |
| 2 | `php artisan sciem:respaldar` | En Webtis (`origin/main`) **solo avisa** y el despliegue continúa **sin respaldo**; en el autónomo (`release/v1.0.0`) **aborta**. Se omite cuando la base está vacía. |
| 3 | `php artisan migrate --force` | **Aborta.** |
| 4 | `php artisan db:seed --force` | **Aborta.** Carga catálogos y la cuenta de sistema, y deja un período académico vigente si no hay ninguno (`AcademicPeriodSeeder`, ver «Período académico vigente»). |
| 5 | `bootstrap-admin.php --from-env` | **Aborta.** Crea el primer administrador humano; si ya existe uno, no hace nada. |
| 6 | `php artisan sciem:limpiar-control-ingreso` | **Solo avisa** y el despliegue continúa. |
| 7 | `php artisan migrate:status` | **Aborta.** |

- **Cuando un paso obligatorio falla**, `app-init` termina con error, `db-finalize` no corre y `web` y `scheduler` no arrancan (dependen de que `db-finalize` termine correctamente). Revisar el motivo con `logs app-init`, corregirlo y repetir `up --build -d`.
- **Respaldo (paso 2).** En la primera instalación (la base no tiene ninguna tabla) se omite, con la línea «Primera instalación (la base no tiene tablas): se omite el respaldo» en el log. Se omite **solo** si `db-state.php` confirma que la base está vacía; si no puede consultarla (por ejemplo, sin conexión), el paso falla en vez de saltarse el respaldo. Si la base tiene tablas pero no la tabla de migraciones, se respalda igual.
- **Limpieza de Redis (paso 6).** Redis conserva sus datos entre despliegues; este paso borra únicamente las claves `entry-control:*` (snapshots del control de ingreso de la versión anterior) con `SCAN`, respetando el prefijo de la aplicación. No usa `KEYS` ni `FLUSHALL`: las sesiones, los límites de peticiones y los locks no se tocan. Es **no fatal** a propósito: si Redis falla en ese momento, las migraciones ya terminaron bien y un problema de Redis no debe dejar el sitio caído. El log muestra `AVISO: no se pudo limpiar Redis; el despliegue continúa`; cuando Redis responda, ejecutar `docker compose ... exec -u www-data web php artisan sciem:limpiar-control-ingreso`.
- **No se ejecuta `queue:restart`** porque `QUEUE_CONNECTION=sync`: no hay un worker que reiniciar. Si algún día se activa una cola real, hay que agregar ese paso.
- **Desplegar fuera de los horarios de examen.** La limpieza elimina los snapshots del control de ingreso de los exámenes abiertos: el sistema los reconstruye, pero durante ese momento el control de ingreso de un examen en curso puede tardar o fallar. Además, `web` y `scheduler` se recrean y se corta el servicio unos instantes. Programar el despliegue cuando no haya exámenes en curso ni próximos a abrirse.
- Los seeders de datos de prueba (`TestData*`, `Sprint*QaSeeder`, `GroupTestDataSeeder`, `RiskCenterTestDataSeeder`) no forman parte de `DatabaseSeeder` ni de ningún script de este directorio, y no deben ejecutarse en producción. Tampoco `migrate:fresh`, `migrate:refresh` ni `db:wipe`.

## Fotos guardadas

Las fotos nuevas se comprimen al subirlas. **El despliegue no modifica las ya guardadas.** Comprimirlas es un procedimiento manual, que infraestructura ejecuta **una sola vez**, con la versión nueva ya desplegada y fuera de los horarios de examen.

> **Este procedimiento no se ensayó.** Antes de usarlo en producción, probarlo completo, incluida la reversión, sobre una copia de la base y de `storage/app`.

El comando reduce las fotos de evidencia, de rechazo de rectificación y de identidad (lado largo 2048 px y JPG calidad 82, salvo que `SCIEM_IMAGEN_LADO_MAX` o `SCIEM_IMAGEN_CALIDAD` digan otra cosa), cambia sus rutas en la base y deja las originales en `storage/app/originales/`.

### Preparación

Los comandos son del Compose institucional y se ejecutan en el servidor, desde la carpeta del despliegue. Reemplazar `PROYECTO` por el nombre del proyecto en ejecución (`docker compose ls`):

```bash
DC="docker compose --env-file .env -f docker-compose.yml -p PROYECTO"
$DC ps -a
```

`ps -a` debe mostrar los contenedores que ya están en marcha. Con otro nombre de proyecto, Compose crearía volúmenes vacíos y no tocaría los datos reales. No redesplegar mientras dure el procedimiento.

Se usa `run --rm --no-deps corvus-scheduler` porque ese servicio monta los mismos volúmenes (`app_storage` y `backups`) y usa la misma configuración de base que `corvus-web`. El `entrypoint` de la imagen ejecuta los comandos como `www-data`: no agregar `-u`.

### 1. Detener la aplicación

```bash
$DC stop corvus-web corvus-scheduler
```

Desde aquí el sitio queda fuera de servicio, y así la base y los archivos no cambian entre la copia y la compresión.

### 2. Respaldar la base y sacar la copia del servidor

```bash
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:respaldar
```

Anotar el nombre que muestra (`sciem_AAAAMMDD_HHMMSS.dump`) y usarlo en lugar de `ARCHIVO.dump`:

```bash
$DC run --rm --no-deps -T corvus-scheduler pg_restore --list /respaldos/ARCHIVO.dump
$DC run --rm --no-deps -T --entrypoint cat corvus-scheduler /respaldos/ARCHIVO.dump > ARCHIVO.dump
$DC run --rm --no-deps -T --entrypoint sha256sum corvus-scheduler /respaldos/ARCHIVO.dump
sha256sum ARCHIVO.dump
```

`pg_restore --list` debe terminar sin errores y las dos sumas deben coincidir. Copiar `ARCHIVO.dump` **fuera del servidor** y comprobar allí la misma suma.

### 3. Copiar `storage/app` y revisar el espacio libre

```bash
$DC run --rm --no-deps -T --entrypoint sh corvus-scheduler -c 'du -sh /var/www/sciem/backend/storage/app; df -h /var/www/sciem/backend/storage'
$DC run --rm --no-deps -T --entrypoint tar corvus-scheduler -C /var/www/sciem/backend/storage -cf - app > storage-app.tar
tar -tf storage-app.tar > /dev/null
sha256sum storage-app.tar
```

El volumen debe tener libre **al menos el tamaño actual de `storage/app`**, porque las originales se conservan junto a las versiones nuevas. El disco donde se escribe `storage-app.tar` necesita ese mismo espacio. Copiar el archivo **fuera del servidor** y comprobar allí la suma.

El respaldo de la base y `storage-app.tar` contienen datos personales: guardarlos en un lugar privado.

### 4. Simular

```bash
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:comprimir-imagenes --dry-run
```

Continuar solo cuando el resumen diga **`Fallidas: 0`**. Cada fallo aparece en una línea `FALLÓ <ruta>: <motivo>`; corregirlo y repetir la simulación. Si no se puede corregir, no aplicar: levantar los servicios (paso 6) y consultar al equipo.

La simulación tiene dos límites:

- No revisa el propietario de los archivos, así que `--aplicar` puede fallar aunque ella dé `Fallidas: 0`.
- Un archivo que la base referencia pero que no existe cuenta como omitido, no como fallido.

### 5. Aplicar

```bash
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:comprimir-imagenes --aplicar
```

Si termina con fallos, esas fotos quedan como estaban. Corregir la causa y repetir el comando, o revertir.

### 6. Verificar y levantar la aplicación

```bash
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:comprimir-imagenes --dry-run
$DC up -d --no-deps --no-recreate corvus-web corvus-scheduler
$DC ps -a
```

La simulación debe decir `Se comprimirían: 0` y `Fallidas: 0`. Con los servicios arriba, abrir en el sistema una evidencia de reporte, una imagen de rechazo de rectificación y una foto de identidad.

### Reversión

Vuelve la base y los archivos al momento de las copias: **se pierde todo lo registrado después**. Decidirla, si es posible, antes de reabrir el sistema. Usar las dos copias de la misma ejecución.

```bash
$DC stop corvus-web corvus-scheduler
$DC run --rm --no-deps -T --entrypoint tar corvus-scheduler -C /var/www/sciem/backend/storage -xpf - < storage-app.tar
$DC run --rm --no-deps -e SCIEM_RESTAURAR_PERMITIDO=true corvus-scheduler php artisan sciem:restaurar ARCHIVO.dump --force
$DC up -d --no-deps --no-recreate corvus-web corvus-scheduler
```

`SCIEM_RESTAURAR_PERMITIDO=true` vale solo para ese contenedor temporal; no hace falta cambiar el `.env`. Antes de restaurar, el comando guarda otro respaldo del estado actual. Si `ARCHIVO.dump` ya no está en `/respaldos` (se conservan los más recientes), pedir a infraestructura que lo devuelva al volumen. Ver `docs/database/respaldo-y-restauracion.md`.

### Borrar las originales

Las originales conservan sus metadatos, incluida la ubicación si la traían. Borrarlas solo después de varios días de uso sin problemas, con las copias externas guardadas y cuando **ya no se vaya a restaurar un respaldo anterior a la compresión**, porque apunta a las rutas antiguas. El borrado no se puede deshacer desde el servidor.

```bash
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:comprimir-imagenes --borrar-originales           # solo cuenta
$DC run --rm --no-deps -T corvus-scheduler php artisan sciem:comprimir-imagenes --borrar-originales --aplicar # borra
```

## Período académico vigente

El despliegue deja un período vigente sin pasos manuales. El paso 4 (`db:seed`) ejecuta `AcademicPeriodSeeder`, que en cada despliegue:

1. Crea, de forma idempotente, los períodos 1 (Semestre 1), 2 (Semestre 2), 3 (Verano) y 4 (Invierno) de la gestión anterior, actual y siguiente, con las fechas de la plantilla guardada en la tabla `periodo` (`mes_inicio`, `dia_inicio`, `mes_fin`, `dia_fin`). Completa las fechas vacías y no toca las que un administrador ya ajustó.
2. **Solo si ningún período está vigente**, activa el que corresponde a la fecha de hoy en `America/La_Paz`. Si hoy cae entre dos períodos (por ejemplo, del 1 al 11 de enero), activa el último que terminó. **Nunca cambia un período vigente existente.**

Cada cambio queda en la bitácora, firmado con la cuenta de sistema. No hay datos de prueba ni pasos de SQL manual.

El período 0 (Anual) no se usa: no se crea ningún `gestion_periodo` del 0 y un trigger de la base impide que sea el vigente. Su fila en el catálogo `periodo` se conserva.

Comprobación (solo lectura), tras `app-init` y `db-finalize` en `Exited (0)`:

```bash
docker compose --env-file .env   -f docker-compose.yml -p sciem-prod   exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v ON_ERROR_STOP=1' <<'SQL'
SELECT p.codigo || '/' || g.anio AS periodo_vigente
  FROM gestion_periodo gp JOIN gestion g USING (id_gestion) JOIN periodo p USING (id_periodo)
 WHERE gp.vigente;
SQL
```

Debe devolver una sola fila. Sin período vigente, las pantallas de materias, grupos y exámenes avisan «No hay un período académico vigente» (HTTP 409) en lugar de fallar.

### Cambio automático al terminar el período (opcional)

Con `SCIEM_PERIODO_AUTOMATICO=true` en el `.env` de `app` y `scheduler` (recrear ambos contenedores), el scheduler ejecuta `sciem:automatizar-periodos` todos los días a las 00:05 en `SCIEM_ZONA_HORARIA`. El comando reemplaza el período vigente **solo cuando su fecha de fin ya pasó**: un período ampliado a mano se respeta. Requiere `schedule:work` activo o cron con `schedule:run` cada minuto. Por defecto está apagado (`false`) y el despliegue no lo necesita.

Mientras no exista la pantalla de administración de períodos, un cambio fuera de esa regla se hace con el procedimiento de `docs/database/periodo-vigente.md`.

## Actualizaciones y datos existentes

`up --build -d` puede repetirse: `migrate` aplica solo migraciones pendientes, los seeders normales son reutilizables, el bootstrap no duplica administradores y `REVOKE` admite repetición. En una actualización autónoma, `app-init` intenta respaldar la base antes de migrar y aborta si falla ese paso. Antes de aplicar cambios de esquema, compruebe que el respaldo se puede recuperar, copie fuera del servidor las evidencias y `APP_KEY`, revise las migraciones y cierre o ponga en mantenimiento el tráfico. Una migración futura que cree esquemas o extensiones puede requerir permisos adicionales; comprobarlo antes de actualizar.

Los volúmenes `pg_data`, `redis_data`, `app_storage` y `backups` conservan datos. **No ejecutar `docker compose down -v`** con datos importantes. El script de `/docker-entrypoint-initdb.d` no se vuelve a ejecutar sobre un volumen existente: una base anterior necesita un procedimiento de migración y permisos propio, no esta instalación inicial. `TestDataSeeder` no se carga en esta instalación; la base empieza vacía y la migración del esquema único (`backend/database/schema/`) la crea al migrar. Si la base ya tiene objetos pero no registra todas las migraciones anteriores, esa migración **aborta sin cambiar nada** (ver `docs/database/migracion-base.md`).

Los respaldos dentro del volumen `backups` no protegen contra la pérdida del servidor. Copiar externamente la base, las evidencias y `APP_KEY`; ensayar una restauración en otra instancia.

## Red, proxy y límites

**Webtis (`origin/main`).** El Compose institucional **no publica ningún puerto**. `corvus-web` y `corvus-scheduler` se conectan a la red interna `corvus_internal` (`REDIS_HOST=corvus-redis`) y a la red externa `coolify`, por donde el proxy llega a Apache (puerto 80 del contenedor). PostgreSQL es externo.

**Autónomo (`release/v1.0.0`).** Compose crea una red interna: `DB_HOST=postgres` y `REDIS_HOST=redis`. Redis no publica puertos. PostgreSQL publica `5433` solo en `127.0.0.1` para administración local o mediante túnel SSH; no queda accesible directamente desde otras PC. Apache expone `127.0.0.1:18080`. Si el proxy está en otro servidor o contenedor, adaptar red y firewall antes de desplegar.

**En ambos perfiles**, el proxy institucional debe:

- Ofrecer HTTPS, conservar `Host` y `Authorization` y reenviar `X-Forwarded-Proto`, `X-Forwarded-For` y `X-Forwarded-Port`.
- Aceptar cargas de al menos **32 MB** (un reporte con 3 archivos de 9 MB pesa hasta 28,3 MB).
- Permitir un **tiempo de lectura de la petición de al menos 120 s**, porque con una conexión lenta estas cargas tardan en llegar. Traefik suele traer 60 s por defecto (`respondingTimeouts.readTimeout` del punto de entrada): confirmarlo con infraestructura.

Detrás del proxy, Laravel tiene que saber que puede confiar en él para tomar la IP real del cliente (límites por IP del RNF-03, bitácora) y el esquema HTTPS. Se declara con `SCIEM_PROXIES_CONFIABLES` en el `.env`:

La tabla siguiente es del perfil autónomo; en Webtis no hay `WEB_BIND_IP` ni `WEB_PORT`, e infraestructura debe indicar qué proxies declarar.

| Situación | `WEB_BIND_IP` / `WEB_PORT` | `SCIEM_PROXIES_CONFIABLES` |
| --- | --- | --- |
| Proxy en el mismo servidor (ejemplo por defecto) | `127.0.0.1` / `18080` | `*` (nadie más llega a Apache) |
| Proxy en otro servidor | IP de la interfaz que ve el proxy / `18080` | IP del proxy, p. ej. `10.0.0.5` (varias separadas por coma) |
| Sin proxy, acceso directo por HTTP | `0.0.0.0` / `80` | vacío |

Nunca usar `*` si Apache es accesible directamente desde la red: un cliente podría falsificar su IP con `X-Forwarded-For`. Antes de publicar, verificar desde clientes distintos la IP que registra la bitácora y que los límites por IP funcionen.

## Rendimiento

- Apache atiende hasta 30 peticiones en paralelo (`apache/mpm-prefork.conf`). Un ingreso masivo de ~1.500 postulantes son unas 10 peticiones por segundo de pocos milisegundos. Subirlo solo si se ven peticiones en espera, siempre por debajo de `max_connections` (100).
- PostgreSQL anota toda consulta de más de 500 ms y toda espera larga de lock (`command` del servicio `postgres`): revisar con `logs postgres` después de un examen. Es evidencia del RNF de rendimiento.
- `web` tiene healthcheck: Apache sirve la SPA y Laravel responde en `/api`. `ps` lo muestra como `healthy`.

Mantener las versiones fijadas en el Dockerfile y los lockfiles; no ejecutar `composer update` ni `npm update` durante el despliegue. `apt-get` se ejecuta **dentro** de la imagen PHP Debian Bullseye, no en el sistema operativo del servidor.
