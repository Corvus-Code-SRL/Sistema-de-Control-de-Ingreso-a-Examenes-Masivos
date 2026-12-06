---
name: sciem-manual
description: Receta del manual de usuario de SCIEM (docs/manual-usuario) — respaldar y recrear la base local, poblar los datos demo (sciem:poblar-demo, --solo-hoy), credenciales, detener el planificador para capturar, ventanas de tiempo de los exámenes de hoy, capturas a 2x y compilación con lualatex. Usar antes de poblar la base demo, tomar capturas o compilar el manual.
---

# Manual de usuario de SCIEM: datos demo, capturas y compilación

Todo corre en la base **local** (WSL + Docker). Nunca contra Supabase: el comando lo impide
(`LocalDatabaseGuard`), pero igual se comprueba antes. Contenedores: `sciem-app-1`, `sciem-postgres-1`,
`sciem-redis-1` y `sciem-scheduler-1`. El entorno se levanta así:
`docker compose -f deployment/docker/docker-compose.dev.yml up -d`; el planificador va aparte, con
`--profile scheduler up -d scheduler`.

## 1. Respaldo (siempre antes de recrear)

`sciem:respaldar` no sirve en el contenedor de la app porque no tiene `pg_dump`. Se respalda desde el de
PostgreSQL:

```bash
F=backend/storage/app/respaldos/sciem_$(date +%Y%m%d_%H%M%S).dump
docker exec sciem-postgres-1 pg_dump -U postgres -d sciem_db -n public -Fc > "$F"
docker exec -i sciem-postgres-1 pg_restore -l < "$F" | head -3   # comprobar que se lee
```

Restaurar: `docker exec -i sciem-postgres-1 pg_restore --clean --if-exists -U postgres -d sciem_db < "$F"`.

## 2. Base vacía (docs/database/migracion-base.md §3)

`migrate:fresh` se niega si quedan objetos fuera del esquema consolidado. Se recrea la base:

```bash
docker exec sciem-postgres-1 dropdb -U postgres --force sciem_db
docker exec sciem-postgres-1 createdb -U postgres sciem_db
docker exec sciem-app-1 php artisan migrate --force
docker exec sciem-app-1 php artisan db:seed --force
docker exec sciem-app-1 php artisan sciem:limpiar-control-ingreso   # instantáneas viejas en Redis
```

No correr `UserSeeder` aparte sobre una base con datos de prueba: pisa ADM0001.

## 3. Poblar

Requisitos: `SCIEM_DEMO_PASSWORD` (8 caracteres o más) en `backend/.env`; `APP_ENV` local; base sin
exámenes; hora entre **08:00 y 18:00** de La Paz. Los exámenes de hoy se arman alrededor de la hora real.

```bash
docker stop sciem-scheduler-1          # obligatorio: el planificador real cierra los exámenes que se están poblando
docker exec sciem-app-1 php artisan sciem:poblar-demo                     # perfil mediano, semilla 2026 (~40 s)
docker exec sciem-app-1 php artisan sciem:poblar-demo --perfil=pequeño    # ~15 s, para probar
docker start sciem-scheduler-1         # solo si no se va a capturar enseguida
```

El perfil `grande` tarda más de 10 minutos. Con el planificador encendido falla siempre.

Al final se muestran las cuentas demo, la contraseña del Auxiliar temporal y la **ventana de cada examen de
hoy**. Las credenciales generadas quedan en `backend/storage/app/demo/credenciales.txt`, ignorado por git.

### Cuentas demo (contraseña: la de `SCIEM_DEMO_PASSWORD`)

| Cuenta | Código | Para |
|---|---|---|
| Verónica Rojas Aliaga | ADM6482915 | Administrador (cap. 5) |
| Néstor Villarroel Céspedes | ADM5139074 | Segundo administrador |
| Marcelo Quispe Vargas | 10458 | Docente principal (cap. 6) |
| Patricia Torrico Ledezma | 10733 | Docente colaboradora |
| Rubén Choque Flores | 10291 | Hoy Administrador; aprobador inactivo en la Central |
| Daniela Huanca Mendoza | 202100317 | Auxiliar con ambiente (cap. 7) |
| Joel Apaza Colque | 202200584 | Auxiliar sin ambiente |
| Gonzalo Siles Torrico | 201900742 | Cambió de Auxiliar a Docente |
| Lucía Céspedes Arnez | 10877 | Cuenta sin rol |
| Wilson Mamani Copa | 202000913 | Contraseña temporal pendiente (cap. 4) |
| Ximena Salazar Ríos | INV + 4, ver la salida | Docente invitado (cap. 8) |
| Auxiliar temporal | TMP + 4, ver la salida | Nota del cap. 7 |

## 4. Exámenes de hoy y `--solo-hoy`

Se arman sobre la hora real del poblado:

| Examen | Grupo | Estado | Para capturar |
|---|---|---|---|
| A Segundo Parcial | BASE DE DATOS I | En curso (empezó hace 75 min, 4 h) | Seguimiento, auxiliares, temporales, situaciones, incidencias pendientes, retiro, intentos |
| B Práctica Evaluada | INTRODUCCION A LA PROGRAMACION | En curso (hace 65 min, 4 h) | Ingreso ordinario cerrado, retrasos, solicitudes del auxiliar, excepcional |
| C Recuperatorio | CALCULO I | En curso, **termina 60 min después del poblado** | «Ampliar» y «Terminar»; invitación «Sin efecto» |
| D Examen de Mesa (MESA) | CALCULO I | Programado, control abierto (empieza en 2 h) | Control de ingreso abierto antes del inicio |

**Ventana de C**: «Ampliar» y «Terminar» solo se pueden capturar antes del fin que imprime el comando.
Avisar a la persona la hora exacta antes de empezar. Terminar C es irreversible: capturar «Ampliar» primero.

Otro día, o pasada la ventana:

```bash
docker stop sciem-scheduler-1
docker exec sciem-app-1 php artisan sciem:poblar-demo --solo-hoy
```

Borra los exámenes de hoy y sus filas, los vuelve a crear con la hora real y rehace los enlaces de registro
de identidad (el planificador manda los «En cola»). Usa `backend/storage/app/demo/contexto.json`, que guarda
el poblado completo. La bitácora conserva las acciones de los exámenes borrados.

De noche (de 08:00 a 22:20), `--desde-ahora` hace lo mismo con horarios cortos: A y B empezaron hace 55 y
45 min, C termina 40 min después del poblado y D abre su control enseguida y empieza en 60 min. Todo termina
antes de las 23:55.

**«Ampliar tiempo»** aparece solo entre la hora de fin de C y su cierre automático (fin + 10 min): capturarlo
en esa ventana con `node herramientas/capturas/docente-hoy.mjs terminar`, que no confirma nada.

## 5. Capturas

Solo capturas reales de SCIEM en marcha con los datos demo, tomadas con Playwright. Nunca imágenes generadas,
dibujadas ni maquetas. Siempre en modo claro (`colorScheme: 'light'`); el modo oscuro solo para la sección
«Modo oscuro» del capítulo 10.

1. Frontend en marcha: `cd frontend && npm run dev` (http://localhost:5173).
2. Un lote por rol: `docs/manual-usuario/herramientas/capturar.sh <rol>...` (`acceso`, `administrador`,
   `docente`, `docente-hoy`, `auxiliar`, `invitado`, `identidad`, `oscuro`, `prueba`). El guion detiene el
   planificador, corre `sciem:poblar-demo --solo-hoy`, toma las capturas y vuelve a encender el planificador
   aunque algo falle. `--desde-ahora` usa los horarios cortos de noche; `--sin-solo-hoy` salta el poblado.
   `docente-hoy` y `auxiliar` necesitan los exámenes de hoy (`hoy.mjs` lee sus ids y los estudiantes de cada
   caso). `auxiliar` cierra el ingreso ordinario del examen A y autoriza una solicitud de retraso como el
   Docente: correrlo una sola vez por poblado (con filtro, `-- retrasos` repite solo esa parte).
   `-- <texto>` guarda solo las capturas cuyo nombre lo contiene (los pasos igual corren).
3. Los guiones están en `herramientas/capturas/<rol>.mjs`; `comun.mjs` tiene el inicio de sesión y el recorte.
   Escritorio 1280×800, celular 390×844, escala 2. El manual muestra todas las capturas de escritorio a la misma
   escala (los 1008 px CSS del área de trabajo ocupan el ancho de la columna) y nunca las reduce: el alto lo
   decide el recorte. `<main>` sin el menú hasta 560 px CSS de alto, diálogos y paneles hasta 700 (`max` para
   otro alto, `anchor: 'bottom'` para recortar desde abajo), `area: 'dialog'` para un diálogo o panel lateral,
   `area: null` para la pantalla completa. La API limita las peticiones por minuto: espaciar las pantallas
   (`docente.mjs` espera 2,5 s entre una y otra). La tarjeta flotante del cronómetro se oculta (`timer(true)` para mostrarla) y
   los avisos de horario se cierran (`notices(true)` para capturarlos).
4. Playwright no es dependencia del proyecto: `capturar.sh` usa el de la caché de npx cuyo Chromium ya está
   descargado (`npx playwright install chromium` si no hay ninguno).
5. Cuentas fijas de captura (`CAPTURE_ACCOUNTS` en `comun.mjs`): 77001 Carla Montaño (Docente, contraseña
   temporal pendiente) y 77002 Rodrigo Ferrufino (sin rol). `administrador.mjs` las registra si no existen y las
   reutiliza si ya están: correrlo no crea duplicados. `acceso.mjs` las usa para el cambio de contraseña y el
   aviso de cuenta sin rol. Correr `administrador` antes que `acceso`.
6. Al final del lote, `capturar.sh` optimiza los PNG nuevos con `pngquant` (calidad 80–95) y `optipng`.
   `identidad.mjs` pone un token conocido (43 caracteres) a dos enlaces de registro del poblado para abrir la
   página pública; solo cambia `token_hash` en la base local.
7. Archivos: `docs/manual-usuario/figuras/<rol>/<seccion>-<nn>.png`. Si falta una figura, el documento
   compila con un recuadro de la proporción real.
8. Al terminar, comprobar con `docker ps` que `sciem-scheduler-1` está «Up».

## 6. Compilar y revisar

```bash
cd docs/manual-usuario
latexmk            # lualatex según .latexmkrc; también desde LaTeX Workshop
herramientas/revisar-huecos.sh   # páginas con mucho espacio en blanco y figuras que faltan
```

Las etiquetas de botones y pantallas se copian del código (`frontend/src`), nunca de memoria. Las diferencias
con las notas del equipo van en `auditoria/discrepancias.md`, no en el manual.
