# Esquema único de la base de datos

El esquema de SCIEM se crea con **una sola migración**,
`backend/database/migrations/2026_12_01_000000_create_consolidated_schema.php`, que ejecuta en orden dos scripts
de `backend/database/schema/`:

| Script | Contenido |
|---|---|
| `sciem_creacion.sql` | Extensión `pgcrypto`, tipos enum, funciones, tablas, triggers e índices. |
| `sciem_datos_catalogo.sql` | Datos de catálogo obligatorios: los 5 períodos (`periodo`), el rol `Auxiliar temporal` y 10 acciones de bitácora. Se puede repetir sin duplicar filas. |

Esa migración reemplaza a las 43 migraciones anteriores (la lista está en la constante `REPLACED_MIGRATIONS` de la
propia migración) y es la **única fuente del esquema**: ya no existen `baseline.sql`, `docs/database/creation-script.sql`
ni los `alter-*.sql`; su historia está en git. `down()` lanza una excepción a propósito: revertir la base borraría
todo el esquema y sus datos.

Los dos scripts deben conservarse en **LF** (`.gitattributes` lo fuerza): con CRLF cambiaría el cuerpo de las funciones
y triggers que crean. Un test lo comprueba.

## Qué hace según el estado de la base

| Estado de la base | Resultado |
|---|---|
| Sin ningún objeto propio de la aplicación | Carga los dos scripts. |
| Con esquema y las 43 migraciones anteriores registradas en `migrations` | No hace nada: ya tiene este mismo esquema. Las migraciones posteriores a esta se aplican con normalidad. |
| Cualquier otro caso (atrasada, a medias, o creada sin migraciones) | **Aborta con un mensaje en español sin cambiar nada.** |

«Sin ningún objeto propio» significa que `public` no tiene tablas, vistas, secuencias, índices, tipos (incluidos los
enum) ni funciones, sin contar lo que pertenece a la tabla `migrations` (ya existe cuando corre la migración: su
índice, su secuencia y sus tipos de fila) ni lo que pertenece a una extensión (`pgcrypto` puede estar creada de antemano).

## 1. Base nueva (PostgreSQL 15 vacío)

```bash
createdb -U postgres sciem_db
cd backend
php artisan migrate
```

Requiere que el usuario pueda ejecutar `CREATE EXTENSION pgcrypto` (el script lo incluye; `pgcrypto` es una
extensión de confianza en PostgreSQL 13 o superior, así que basta con poder crear objetos en la base). En producción,
`deployment/docker/postgres/init/01-sciem.sh` la crea de antemano y el rol de la aplicación no necesita permisos de
superusuario. El paquete Sanctum no ejecuta su propia migración de `personal_access_tokens`: la tabla ya está en el esquema
(`AppServiceProvider` llama a `Sanctum::ignoreMigrations()`).

## 2. Base que ya tiene el esquema (compartida o de producción)

Si la base ya tiene objetos de SCIEM y las 43 migraciones anteriores están registradas, la migración consolidada
solo se registra. Laravel puede aplicar en la misma ejecución las migraciones posteriores pendientes.

### Comprobación previa de solo lectura

Laravel 8 devuelve resultados vacíos para los `SELECT` en modo `migrate --pretend`. La migración consolidada depende de
esas consultas para inspeccionar el esquema y el historial, así que ese modo no permite comprobar cuál sería su resultado.

1. Conéctese a la base de destino con un rol de solo lectura. Confirme que es la misma conexión que usará Laravel,
   incluida la configuración efectiva si está en caché. En PostgreSQL, verifique la base y si existe la tabla de historial.

   ```sql
   SELECT current_database() AS base, to_regclass('public.migrations') AS historial;
   ```

2. Si existe `public.migrations`, consulte los nombres registrados.

   ```sql
   SELECT migration, batch
   FROM public.migrations
   ORDER BY batch, migration;
   ```

   Si figura `2026_12_01_000000_create_consolidated_schema`, Laravel ya la considera aplicada. Si falta y la base tiene
   objetos de SCIEM, compare los nombres, sin la extensión `.php`, con cada entrada de `REPLACED_MIGRATIONS` en la
   [migración consolidada](../../backend/database/migrations/2026_12_01_000000_create_consolidated_schema.php).
   `php artisan migrate:status` permite ver las migraciones presentes en el código actual. Las 43 sustituidas ya no tienen
   archivos en esa versión, por lo que su comprobación se hace en la tabla de historial.

3. Inspeccione las definiciones de `public` con un volcado **solo de esquema** (`pg_dump --schema-only --schema=public`)
   contra el mismo destino, con un cliente compatible. Compare tablas, tipos, funciones, índices y triggers con
   [`sciem_creacion.sql`](../../backend/database/schema/sciem_creacion.sql) y con las migraciones posteriores que figuren
   como aplicadas. La guarda distingue los objetos de la aplicación de los objetos de extensiones y de los asociados
   a `migrations`. El historial por sí solo no verifica las definiciones.

Si la consolidada está pendiente y una base compartida ya tiene objetos de SCIEM, la guarda aborta cuando faltan
migraciones anteriores o no hay un historial utilizable. En ese caso **no se recrea**. Se lleva primero al día con la
versión anterior del código (la que aún trae las migraciones individuales, es decir el commit `ff7b44ae` o uno
anterior) y después se actualiza al código nuevo. Antes de cualquier cambio en una base compartida o de producción
se hace un [respaldo](respaldo-y-restauracion.md).

Diferencia del esquema de Supabase frente al de una base local: `pgcrypto` vive en el esquema `extensions` (no en
`public`), y Supabase trae sus propios esquemas (`auth`, `storage`, `realtime`...). No afectan a `public`.

## 3. Base LOCAL atrasada o a medias

Si `migrate` aborta en una base **local de desarrollo** (por ejemplo, creada con una versión anterior del código), no se
actualiza desde aquí: se recrea vacía. Solo hágalo con una base local cuyos datos no importen; **nunca con la base
compartida (Supabase) ni con la de producción**.

Con PostgreSQL propio:

```bash
dropdb -U postgres sciem_db      # ATENCIÓN: borra todos los datos de esa base local
createdb -U postgres sciem_db
cd backend
php artisan migrate
```

Con Docker Compose de desarrollo (borra los datos locales de `sciem_db` y `sciem_test`):

```bash
cd deployment/docker
docker compose -f docker-compose.dev.yml down -v
docker compose -f docker-compose.dev.yml up -d
docker compose -f docker-compose.dev.yml exec app php artisan migrate
```

Antes de recrear, confirme con `DB_HOST` y `DB_DATABASE` del `backend/.env` que apuntan a su base local y no a la
compartida.

## 4. Cambios estructurales nuevos

Los dos scripts no se editan después de desplegarse: todo cambio estructural va en una **migración nueva**
(`php artisan make:migration ...`) con su `up()` y su `down()`. Un cambio de datos de catálogo también va en una
migración (o en el seeder correspondiente), no en `sciem_datos_catalogo.sql`.

## 5. Pruebas automáticas

`tests/TestCase.php` arma `sciem_test` con `php artisan migrate` (esta migración y las posteriores), después de comprobar
que la base se llama `sciem_test` y que el host es local: si no, aborta antes de borrar nada. Así las pruebas siempre ven el
esquema que producen las migraciones.

`tests/Feature/Database/ConsolidatedSchemaMigrationTest.php` prueba la guarda: esquema vacío (con y sin `pgcrypto`
creada de antemano), base al día, base atrasada, a medias o sin migraciones registradas, y que `down()` se niega.
Cada prueba reconstruye `public` dentro de una transacción que siempre se revierte.
