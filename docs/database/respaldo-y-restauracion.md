# Respaldo y restauración de la base (RNF-04)

Si la base se cae, se corrompe o alguien borra datos por error, se vuelve al último respaldo. Este documento
dice cómo se respalda, cómo se restaura y cómo comprobar que un respaldo sirve **antes** de necesitarlo.

> **Los respaldos (`.dump`) contienen datos personales reales**: nombres, códigos SIS, CI, incidencias.
> Nunca se suben a git, nunca se dejan en una carpeta compartida ni en un Drive compartido y nunca se envían
> por chat o por correo. `*.dump` y `*.dump.parcial` están en el `.gitignore` y `storage/app` también, pero eso
> es una red de seguridad, no una autorización: el comando se niega a guardar en un directorio que esté
> dentro de una copia de git (salvo `storage/app`).

## Dónde corre cada cosa

| Entorno | Servidor PostgreSQL | Cliente de respaldo y restauración |
| --- | --- | --- |
| **Producción institucional en Webtis** | Instancia externa administrada institucionalmente. El equipo informó PostgreSQL 18.6. | El Dockerfile de `main` instala `pg_dump` y `pg_restore` de la familia 18. Infraestructura debe confirmar las versiones efectivas. |
| **Perfil autónomo de referencia** | PostgreSQL 15.0 del Compose autónomo. | La imagen autónoma documentada incorpora el cliente 15.0. |
| **Desarrollo local** | Cada integrante usa su instancia. El Compose de desarrollo usa PostgreSQL 15.0. | Use un cliente local compatible o el que trae el contenedor PostgreSQL. La imagen PHP de desarrollo carece de estos binarios. |

Consulte los [perfiles de despliegue](../../deployment/docker/PRODUCCION.md#perfiles-de-despliegue). Supabase quedó como antecedente de la configuración inicial.

## Qué hace

| Comando | Qué hace |
|---|---|
| `php artisan sciem:respaldar` | `pg_dump` del esquema `public` (formato custom, comprimido) en `sciem_AAAAMMDD_HHMMSS.dump` (hora de La Paz) dentro del directorio de respaldos. Deja solo los **7** más recientes. |
| `php artisan sciem:restaurar` | Lista los respaldos guardados. Siempre se puede ejecutar. |
| `php artisan sciem:restaurar <archivo>` | Restaura. **Se niega salvo que `SCIEM_RESTAURAR_PERMITIDO=true`**, respalda primero la base actual y carga el respaldo en una sola transacción: si algo falla, la base queda como estaba. |

- El respaldo de SCIEM abarca el esquema `public`.
- Al restaurar se borran y recrean las tablas, tipos y funciones del respaldo, pero **no el esquema `public` en
  sí** (borrarlo arrastraría la extensión `pgcrypto`).
- La contraseña de la base viaja por el entorno del proceso (`PGPASSWORD`), nunca en la línea de comandos ni en
  los mensajes de error. `pg_dump` y `pg_restore` se ejecutan **sin shell**: una ruta con espacios, como
  `C:\Program Files\...`, funciona tal cual, sin comillas adicionales.
- Un respaldo que falla a la mitad no deja archivo: se escribe como `.parcial` y se renombra al terminar.
- La retención **nunca borra** el respaldo que acaba de crear, ni el respaldo previo de una restauración, ni el
  archivo que se está restaurando (aunque eso deje temporalmente más de 7).
- Si `pg_dump` falla, `sciem:respaldar` termina con código 1 y deja el error en `storage/logs/laravel.log`: es
  la señal para el respaldo diario, que corre sin nadie mirando.

## Variables del `.env`

| Variable | Por defecto | Para qué |
|---|---|---|
| `SCIEM_PG_DUMP` | `pg_dump` | Ruta de `pg_dump`. |
| `SCIEM_PG_RESTORE` | `pg_restore` | Ruta de `pg_restore`. |
| `SCIEM_RESPALDO_DIRECTORIO` | `storage/app/respaldos` | Carpeta de los respaldos. |
| `SCIEM_RESPALDO_RETENCION` | `7` | Cuántos respaldos se conservan. |
| `SCIEM_RESPALDO_DIARIO` | `false` | Programa el respaldo diario en el planificador de Laravel. **Solo `true` en el servidor de producción.** |
| `SCIEM_RESPALDO_HORA` | `03:15` | Hora del respaldo diario, en hora de La Paz. |
| `SCIEM_RESTAURAR_PERMITIDO` | `false` | Habilita `sciem:restaurar`. Solo `true` mientras se restaura. |
| `SCIEM_RESPALDO_TIMEOUT` | `1800` | Segundos máximos de cada `pg_dump` o `pg_restore`. |

### Rutas de Windows en el `.env`: comillas simples o barras `/`

En el `.env` **no use comillas dobles con rutas de Windows**. Con comillas dobles, `\r`, `\n` y `\t` se
convierten en caracteres de control (en `D:\respaldos`, el `\r` pasa a ser un retorno de carro), y cualquier
otra barra invertida (`\P` de `\Program Files`, `\b` de `\bin`) hace que la aplicación **falle al arrancar**
con «Encountered an unexpected escape sequence». Use comillas simples, o barras normales:

```bash
SCIEM_PG_DUMP='C:\Program Files\PostgreSQL\15\bin\pg_dump.exe'
SCIEM_PG_RESTORE='C:\Program Files\PostgreSQL\15\bin\pg_restore.exe'
SCIEM_RESPALDO_DIRECTORIO='D:\respaldos\sciem'
# equivalente, con barras:
# SCIEM_RESPALDO_DIRECTORIO=D:/respaldos/sciem
```

## Producción institucional en Webtis

El cliente de `pg_dump` debe ser de la misma versión mayor que el servidor o de una mayor. Compruebe
`pg_dump --version` y `pg_restore --version` en la imagen efectiva y confirme con infraestructura la versión
del servidor antes del despliegue. Webtis usa los servicios `corvus-init`, `corvus-web` y `corvus-scheduler` de
`main`. El volumen de respaldos se monta en `/respaldos`. Verifique el directorio efectivo, el espacio disponible
y los permisos de escritura y lectura de la cuenta de servicio.

Cuando la base contiene tablas, `corvus-init` intenta el respaldo previo a las migraciones. Si falla ese respaldo,
el script institucional registra un aviso y prosigue. Antes de autorizar una actualización con datos existentes,
el operador debe confirmar que dispone de un respaldo recuperable. Consulte la
[secuencia institucional](../../deployment/docker/PRODUCCION.md#perfil-institucional-webtis).

Configure el respaldo diario mediante el planificador de Laravel solo en producción, con `SCIEM_RESPALDO_DIARIO=true`
y la hora aprobada (`SCIEM_RESPALDO_HORA`, en hora de La Paz). Puede verificar la programación con
`php artisan schedule:list` en el entorno correspondiente. Mantenga una copia externa y privada del respaldo,
de las evidencias de la aplicación y de las claves necesarias para una recuperación. Guarde las claves por
separado del archivo de datos.

## Desarrollo local con Docker

La imagen de desarrollo (`sciem-php:dev`, Debian 11) **no incluye `pg_dump` ni `pg_restore`**, a propósito: el
repositorio de PostgreSQL para esa versión de Debian está archivado y instalar su cliente reemplaza la `libpq`
de todos los desarrolladores. Dentro de ese contenedor, `sciem:respaldar` falla con
`pg_dump terminó con el código 127 … Revise SCIEM_PG_DUMP y SCIEM_PG_RESTORE`.

Si necesita un respaldo de la base **local** de Docker, hay dos caminos:

1. **`pg_dump` del propio contenedor de PostgreSQL** (trae su cliente). Se escribe a un archivo dentro del
   contenedor y se copia afuera (no use `>` en PowerShell: corrompe el binario):

    ```bash
    DC="docker compose -f deployment/docker/docker-compose.dev.yml"
    $DC exec postgres pg_dump -U postgres --format=custom --no-owner --no-privileges --schema=public \
        --file=/tmp/sciem_local.dump sciem_db
    $DC cp postgres:/tmp/sciem_local.dump ./sciem_local.dump
    ```

   El `.dump` queda en la carpeta actual: borre o mueva ese archivo cuando termine (está ignorado por git, pero
   tiene los mismos datos que la base).

2. **Cliente instalado en su máquina** (PostgreSQL ≥ 15, basta «Command Line Tools»; o `postgresql-client`
   en WSL) y `php artisan sciem:respaldar` ejecutado **fuera** del contenedor, con `SCIEM_PG_DUMP` apuntando
   a ese cliente. Solo aplica si tiene PHP en su máquina.

Para **restaurar** en local no use `sciem:restaurar`: reconstruya la base con `migrate` y los seeders, o
cargue el respaldo en una base **nueva** como en [Comprobar que un respaldo sirve](#comprobar-que-un-respaldo-sirve-una-vez-al-mes).

## Antes de una operación riesgosa

Antes de un cambio autorizado sobre una base con datos que deban conservarse, verifique la conexión efectiva y el respaldo según su perfil:

```bash
php artisan sciem:respaldar
```

y anotar el nombre del archivo que muestra.

## Restaurar

`sciem:restaurar` **reemplaza todos los datos** de la base de la conexión actual y tiene varias protecciones:

1. **`SCIEM_RESTAURAR_PERMITIDO`.** Si es `false` (el valor por defecto) el comando se niega antes de hacer nada:
   «La restauración está deshabilitada en esta máquina…». Listar los respaldos sí se puede siempre.
2. **Producción exige `--force`**, y `--force` sigue exigiendo `SCIEM_RESTAURAR_PERMITIDO=true`.
3. **Confirmación escrita.** El comando muestra el host y la base que va a reemplazar y pide **escribirlos**:
   primero el host exacto y luego el nombre exacto de la base (se distingue mayúsculas de minúsculas), y
   después responder `yes`. En **producción**, `--force` salta esa confirmación; en cualquier otro entorno
   `--force` no salta nada.
4. **Guarda de la implementación.** Para un host terminado en `supabase.com` o `supabase.co`, el comando conserva la
   exigencia de `--supabase`. Esa guarda no describe un entorno vigente de SCIEM.
5. **Respaldo previo.** Antes de restaurar guarda un respaldo de cómo está la base (salvo `--sin-respaldo-previo`,
   solo si la base está tan rota que `pg_dump` no puede leerla).

### Procedimiento

1. Avisar al equipo y detener lo que escriba en la base (el planificador, el backend). `pg_restore` espera a que
   se liberen las tablas que otros están usando.
2. **Habilitar la restauración** poniendo `SCIEM_RESTAURAR_PERMITIDO=true` en el `.env` **solo mientras restaura**.
3. Ver los respaldos y restaurar el elegido:

    ```bash
    php artisan sciem:restaurar
    php artisan sciem:restaurar sciem_20261111_031500.dump
    # en producción:
    php artisan sciem:restaurar sciem_20261111_031500.dump --force
    ```

4. **Volver a poner `SCIEM_RESTAURAR_PERMITIDO=false`** en cuanto termine.
5. Revisar `php artisan migrate:status`. El respaldo trae su propia tabla `migrations`: si es de antes de una
   migración, esa migración aparece en `No` y **sus tablas nuevas siguen en la base** (no estaban en el respaldo,
   así que no se borraron). Antes de volver a migrar, coordinar con el líder.
6. Volver a encender el backend y el planificador.

> **Con `config:cache`.** Si el servidor usa la configuración cacheada, un cambio en el `.env` **no tiene
> efecto** hasta volver a generarla. Después de **cada** cambio de `SCIEM_RESTAURAR_PERMITIDO` (al habilitar y al
> deshabilitar) ejecute `php artisan config:cache` de nuevo, o `php artisan config:clear` si no usa la caché.
> Una variable de entorno puesta solo en la sesión de la consola tampoco se aplica con la configuración cacheada.

## Comprobar que un respaldo sirve (una vez al mes)

Un respaldo que nunca se restauró no está probado. Se prueba en una base **nueva y descartable**, nunca en la
de producción, en una institucional compartida ni en una base de desarrollo con datos que deban conservarse.
En la instancia de pruebas (con `psql` del cliente de PostgreSQL en el `PATH`):

```bash
createdb -U postgres sciem_restore_prueba
pg_restore --no-owner --no-privileges --exit-on-error -U postgres -d sciem_restore_prueba \
  "D:\respaldos\sciem\sciem_20261111_031500.dump"
psql -U postgres -d sciem_restore_prueba -c "select count(*) from usuario;" -c "select max(fecha_hora) from log;"
dropdb -U postgres sciem_restore_prueba
```

Si las cifras coinciden con las de la base de origen (la última fila de `log` es de la hora del respaldo), el
respaldo sirve. Borre la base de prueba al terminar: tiene datos reales.

## Qué no cubre

- Los archivos que viven fuera de la base, como las evidencias de reportes (`storage/app/evidencias`): de ellos
  solo se respalda la ruta guardada. Copie esa carpeta junto con el `.dump` semanal.
- El archivo `.env`: guárdelo aparte, en un lugar privado.

## Comprobaciones antes de habilitar el respaldo institucional

- Confirme la versión del cliente y el acceso a la instancia autorizada con el operador de Webtis.
- Verifique que el destino persistente tenga espacio, permisos restringidos y que quede fuera de un checkout.
- Confirme que la ejecución programada produzca un archivo completo y revise el registro de errores del planificador.
- Pruebe la recuperación en una instancia aislada y descartable, con la versión y claves correspondientes. Verifique
  la presencia del esquema, el historial de migraciones y las evidencias externas necesarias.
- Registre la verificación y el resultado de la recuperación antes de dar el respaldo por válido.
