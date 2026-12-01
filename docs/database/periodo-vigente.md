# Gestión, período vigente y oferta académica

El año académico, el período y lo que se dicta en cada uno están normalizados (esquema único,
`backend/database/schema/sciem_creacion.sql`; ver `migracion-base.md`):

| Tabla | Qué es | Notas |
|---|---|---|
| `gestion` | El año académico (`anio`) | Único, entre 2000 y 2100. |
| `periodo` | Catálogo fijo, cargado por `sciem_datos_catalogo.sql`: `1` Semestre 1, `2` Semestre 2, `3` Verano, `4` Invierno (y `0` Anual, que se conserva pero no se usa) | `codigo` es el número con el que la UMSS escribe el período. No se edita desde la aplicación. Las columnas `mes_inicio`, `dia_inicio`, `mes_fin` y `dia_fin` guardan la plantilla de fechas de cada período (migración `add_period_date_templates`). |
| `gestion_periodo` | La instancia (**1/2026**, **2/2026**, **3/2026**…) | `vigente` marca el período en curso; un índice parcial permite **a lo sumo uno**. |
| `oferta_academica` | Los pares materia-carrera que se dictan en un período | Clave `(id_carrera, id_materia, id_gestion_periodo)`. El catálogo (`materia`, `materia_carrera`) es permanente; una materia que no se ofrece un período no tiene fila ahí y puede ofertarse de nuevo después. |
| `grupo` | Pasa a `id_gestion_periodo` y **pierde** `gestion` | Una clave compuesta a `oferta_academica` impide registrar un grupo en un período donde su materia no se ofrece. |
| `convocatoria_admision` | Pasa a `id_gestion_periodo` y pierde `gestion` | Módulo Admisiones, independiente del Académico. |

## `estado` y `vigente` no significan lo mismo

| Columna | Qué dice | Valores |
|---|---|---|
| `estado` | El **registro** está habilitado o deshabilitado. Es la misma convención de todas las tablas (`gestion`, `gestion_periodo`, `materia`, `carrera`, `oferta_academica`…). | `ACTIVO` / `INACTIVO` |
| `vigente` | Cuál es **el** período en curso. Hay uno solo en todo el sistema. | `true` en una fila; `false` en las demás |

Un período puede estar `ACTIVO` (habilitado, se puede elegir para registrar grupos de un semestre que
ya pasó) sin ser el `vigente`. Antes la columna se llamaba `activo` y se confundía con `estado`.

## Etiqueta y nombre en la API

En toda la interfaz el período se escribe con la forma estándar de la UMSS: **`{codigo}/{anio}`**, para
todos los períodos (`1/2026`, `2/2026`, `3/2026` Verano, `4/2026` Invierno).

| Campo (`GET /api/periodos` y `periodo` de un grupo) | Contenido | Ejemplo |
|---|---|---|
| `id_periodo` | `gestion_periodo.id_gestion_periodo` | `2` |
| `etiqueta` | Forma estándar `{codigo}/{anio}`: es la que se muestra | `1/2026` |
| `nombre_periodo` | Nombre del catálogo (texto secundario, p. ej. un *tooltip*) | `Semestre 1` |
| `gestion` | Año de la gestión | `2026` |
| `vigente` | Es el período en curso (solo en `GET /api/periodos`) | `true` |

El frontend **no construye etiquetas**: muestra `etiqueta` y, como mucho, `nombre_periodo` como ayuda.

> **Deuda para el Sprint 4.** Las claves de `meta` conservan el nombre histórico: `id_periodo_activo`,
> `es_periodo_activo` y `nombre_periodo_activo` (esta última lleva la **etiqueta**, `2/2026`). Hay que
> renombrarlas a `…_vigente` / `etiqueta_periodo_vigente` junto con el frontend. Mientras tanto
> `SubjectCatalogService::activePeriodId()` y `ActivePeriodNotConfiguredException` mantienen su nombre.

## El período vigente no se configura por entorno

El período vigente es la fila de `gestion_periodo` con `vigente = true`, que lee
`SubjectCatalogService::activePeriodId()`. Si ninguna lo es, la API responde **409** con el mensaje
«No hay un período académico vigente. Contacte al administrador del sistema para que lo configure.» y el
`motivo` estable `sin_periodo_vigente`; el frontend lo muestra en pantalla sin ofrecer reintentar
(`GET /api/periodos` sigue funcionando y devuelve `meta.id_periodo_activo = null`).

**Solo los períodos 1, 2, 3 y 4.** El período 0 (Anual) puede solaparse con los demás: su fila de catálogo se
conserva, pero el sistema nunca crea un `gestion_periodo` del 0 y un trigger de la base
(`trg_gestion_periodo_vigente_no_anual`, migración `prevent_annual_period_as_current`) impide que sea el vigente.
Un índice parcial único (`unq_gestion_periodo_vigente`) impide que haya dos vigentes. Un 0 vigente que ya
existiera antes de la migración no se borra: se reemplaza con el procedimiento de más abajo.

### Qué hace el sistema por sí solo

| Cuándo | Qué hace | Qué nunca hace |
|---|---|---|
| **Despliegue** (`db:seed`, `AcademicPeriodSeeder`) | Crea los períodos 1 a 4 de la gestión anterior, actual y siguiente con las fechas de la plantilla (y completa las vacías). Si **no hay un período vigente**, activa el de hoy en `America/La_Paz` (si hoy cae entre dos períodos, el último que terminó). | Cambiar un período vigente existente. |
| **Tarea diaria** (opcional, `SCIEM_PERIODO_AUTOMATICO=true`, 00:05, `sciem:automatizar-periodos`) | Hace lo anterior y, además, reemplaza el vigente **solo si su `fecha_fin` ya pasó**. | Cambiar un vigente que sigue en curso (un período ampliado a mano se respeta) ni activar el período 0. |

Las fechas por defecto salen de la plantilla de `periodo`: 3 (Verano), 12 de enero–19 de febrero; 1 (Semestre 1),
20 de febrero–7 de julio; 4 (Invierno), 8 de julio–7 de agosto; 2 (Semestre 2), 8 de agosto–31 de diciembre. Para
cambiar el calendario se actualizan esas columnas (o las fechas de cada `gestion_periodo`); no hay fechas fijas en
el código. Del 31 de diciembre al 11 de enero ningún período está en curso, así que el vigente sigue siendo el 2 del
año anterior hasta que empieza el 3. Cada cambio queda en la bitácora con la cuenta de sistema. Si se habilita la
tarea diaria hace falta `schedule:work` o cron con `schedule:run` cada minuto.

También se puede ejecutar a mano: `php artisan sciem:automatizar-periodos`.

**Fuera de alcance (historia aparte):** la pantalla para administrar gestiones y períodos y la capacidad
(RNF-01) que la protegería. Hasta entonces los cambios fuera de las reglas anteriores se hacen con SQL o `tinker`.

### Fijar el período vigente (base compartida)

Un solo `UPDATE` no alcanza: el índice parcial no admite dos filas vigentes ni siquiera por un instante,
así que se apaga el anterior y se enciende el nuevo **dentro de una transacción**.

```sql
BEGIN;
UPDATE gestion_periodo SET vigente = false WHERE vigente;
UPDATE gestion_periodo SET vigente = true  WHERE id_gestion_periodo = 3;   -- el período que arranca
COMMIT;

SELECT id_gestion_periodo FROM gestion_periodo WHERE vigente;               -- debe devolver una sola fila
```

Con `tinker` es lo mismo:

```bash
php artisan tinker --execute="
DB::transaction(function () {
    DB::table('gestion_periodo')->where('vigente', true)->update(['vigente' => false]);
    DB::table('gestion_periodo')->where('id_gestion_periodo', 3)->update(['vigente' => true]);
});
"
```

### Crear la gestión y el período del próximo semestre

```bash
php artisan tinker --execute="
\$year = App\Models\AcademicYear::firstOrCreate(['anio' => 2027], ['estado' => 'ACTIVO']);
\$type = App\Models\PeriodType::where('codigo', 1)->first();   // 1, 2, 3 Verano, 4 Invierno (nunca 0)
App\Models\Period::create([
    'id_gestion' => \$year->id_gestion,
    'id_periodo' => \$type->id_periodo,
    'fecha_inicio' => '2027-02-01',   // opcional
    'fecha_fin' => '2027-06-30',      // opcional
    'vigente' => false,
    'estado' => 'ACTIVO',
]);
"
```

### Ofertar materias en un período

Una materia aparece en «Materias» del docente, y admite grupos, solo si tiene una oferta ACTIVA en el
período vigente (o en el que se elija al registrar el grupo). Para ofertar en el período `3` todos los
pares activos de una carrera, de forma idempotente:

```sql
INSERT INTO oferta_academica (id_carrera, id_materia, id_gestion_periodo)
SELECT id_carrera, id_materia, 3
FROM materia_carrera
WHERE estado = 'ACTIVO' AND id_carrera = 1
ON CONFLICT DO NOTHING;
```

Una materia que deja de dictarse simplemente no recibe oferta en el período siguiente; los grupos que
ya tuvo siguen ligados a la oferta de su período.

## Verificación

```sql
SELECT gp.id_gestion_periodo, g.anio, p.codigo, p.nombre, gp.vigente, gp.estado
FROM gestion_periodo gp
JOIN gestion g ON g.id_gestion = gp.id_gestion
JOIN periodo p ON p.id_periodo = gp.id_periodo
ORDER BY gp.id_gestion_periodo;                          -- a lo sumo un vigente

SELECT count(*) FROM oferta_academica;                   -- una fila por par ofertado
```

`GET /api/periodos` debe listar los períodos con `etiqueta` (`1/2026`, `2/2026`),
`nombre_periodo` (`Semestre 1`, `Semestre 2`) y `vigente`, y «Materias» del docente debe mostrar los
pares ofertados en el período vigente.
