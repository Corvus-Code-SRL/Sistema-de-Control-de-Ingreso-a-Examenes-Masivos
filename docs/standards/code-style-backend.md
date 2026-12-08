# Estilo de código backend

Este estándar se aplica al código PHP de `backend/`.

## Idioma y nombres

- Identificadores propios de la aplicación en inglés. Incluye clases, métodos, funciones, variables, constantes y enums.
- Tablas, columnas, claves foráneas y sus referencias en consultas, modelos, migraciones y relaciones en español, tal como están definidas en la base de datos. Mantenga sus nombres originales.
- Métodos del framework con su nombre original, por ejemplo `where()`, `select()`, `with()` y `belongsTo()`.
- Rutas API en kebab-case. Los términos del dominio pueden ir en español.
- En identificadores técnicos, como tablas, columnas y rutas, sustituya la `ñ` por `ni`. Escriba los comentarios y encabezados de documentación en español, con la ortografía habitual.

| Elemento | Convención | Ejemplo |
| --- | --- | --- |
| Clases | PascalCase, normalmente en inglés | `Subject`, `SubjectController` |
| Métodos y funciones | camelCase, en inglés, verbo y sustantivo | `getSubjectsByTeacher()` |
| Variables | camelCase, en inglés | `$selectedSubject` |
| Tablas de BD | snake_case, en español, en singular y según el esquema | `grupo`, `examen_estudiante` |
| Columnas | snake_case, en español | `fecha_creacion`, `esta_activa`, `anio` |
| Rutas API | kebab-case, con términos del dominio en español cuando corresponda | `/api/docente/materias` |
| Migraciones | snake_case, con la referencia a la tabla en español | `create_auxiliar_temporal` |
| Constantes y enums | SCREAMING_SNAKE_CASE, normalmente en inglés | `TEACHER_ROLE` |

```php
$selectedSubject = DB::table('materia')
    ->where('anio', $currentYear)
    ->where('esta_activa', true)
    ->first();
```

## Formato PSR-12

- Use cuatro espacios por nivel de sangría. Se prohíben las tabulaciones.
- Limite las líneas a 120 caracteres. Se recomiendan 80.
- Coloque la llave de apertura de clases y métodos en una línea nueva y la de estructuras de control en la misma línea.
- Escriba una instrucción por línea y un solo `use` por línea de importación.
- Deje un espacio después de las comas y a ambos lados de los operadores binarios.
- Ejecute el linter PHP CodeSniffer o StyleCI antes de cada commit. La [configuración de StyleCI](../../backend/.styleci.yml) está en el repositorio.

## Capas de la API

- Use un controlador por recurso en `app/Http/Controllers/<Modulo>/`. El controlador recibe la solicitud, delega la operación al Service y devuelve la respuesta. Mantenga la lógica de negocio y las consultas Eloquent fuera del controlador y del modelo.
- Valide siempre mediante Form Requests (`php artisan make:request`). Laravel valida el Form Request declarado antes de ejecutar el método del controlador. Evite dispersar validaciones manuales.
- Mantenga la lógica de negocio y las transacciones `DB::transaction` en `app/Services/`. Los controladores y los Requests no se llaman entre módulos. Los Services pueden inyectar Services de otros módulos, respetando la separación de las dos Centrales de Riesgo.
- En los modelos Eloquent, declare `protected $table` con el nombre de tabla del esquema, por ejemplo `'grupo'`. Nombre las relaciones en camelCase y declare su tipo de retorno, como en `groups()` y `teachers()`.
- Reserve `app/Support/` para mecanismos transversales de caché, almacenamiento y respuesta HTTP, entre otros. `Support/` no depende de `Services/`.
- Declare las rutas por módulo en `routes/api/<modulo>.php`. [`routes/api.php`](../../backend/routes/api.php) las carga en el grupo `auth:sanctum`. Fuera de ese grupo están `POST /api/auth/login`, con `throttle:login`, y `POST /api/registro-identidad/consultar` y `POST /api/registro-identidad`, con `throttle:identity`. El [contrato de autenticación](../api/autenticacion.md) detalla las condiciones de acceso.
- Resuelva el actor en la capa HTTP y entréguelo al Service como argumento explícito. Consulte el [estándar de usuario actual](../architecture/usuario-actual.md) para distinguir `CurrentUser` de `SystemActor`.

## Comentarios y PHPDoc

Use un solo encabezado breve en español para explicar el propósito de un archivo relevante. Puede omitirlo en archivos repetitivos, genéricos, autogenerados o cuya función resulte evidente. Use PHPDoc multilínea y conserve las anotaciones técnicas pertinentes.

Ejemplo de encabezado tomado del estándar del equipo:

```php
/**
 * Gestiona la consulta y asignación de materias disponibles para los docentes.
 *
 * @param  Request  $request
 * @return JsonResponse
 */
class SubjectController extends Controller
{
    // ...
}
```

Reduzca al mínimo los comentarios dentro del código. Úselos para una decisión de negocio que no resulte evidente, una validación o restricción especial, una solución temporal o incompatibilidad conocida, o un procedimiento complejo que los nombres por sí solos no puedan aclarar. Evite describir instrucciones evidentes o recorrer una función línea por línea.

Comentario útil:

```php
// Se excluyen las materias archivadas aunque todavía tengan docentes asignados.
$activeSubjects = $subjects->where('esta_archivada', false);
```

Comentario que se debe evitar:

```php
// Se obtienen todas las materias
$subjects = Subject::all();
```

## Persistencia, respuestas y pruebas

- Impida las consultas N+1 con `with()` o `withCount()`.
- Proteja la asignación masiva con `$fillable`. Queda prohibido `$guarded = []`.
- Mantenga el formato común de las respuestas API, `{ data, mensaje }` o `{ data, meta }`. Use Resources para transformar los datos de salida y consulte el contrato de cada operación.
- Mantenga `APP_DEBUG=false` en producción para evitar exponer trazas de ejecución.
- Incluya al menos una prueba en `Tests\Feature` por cada Historia de Usuario con backend, con cobertura de sus criterios de aceptación.

## Fuentes

- `.claude/rules/code-style-backend.md` aporta el estándar de PHP, los ejemplos y las reglas obligatorias.
- `AGENTS.md` y `CLAUDE.md` detallan la delegación, los límites entre módulos, las transacciones y la organización de `Support/`.
- La [arquitectura](../architecture/overview.md#3-backend), el [flujo de la API](../../README.md#arquitectura) y la [documentación de usuario actual](../architecture/usuario-actual.md) complementan las responsabilidades de cada capa.
