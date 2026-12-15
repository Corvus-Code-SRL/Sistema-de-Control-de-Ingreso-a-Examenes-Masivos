<?php

use App\Models\Role;
use App\Support\SystemAccounts;

return [

    /*
    |--------------------------------------------------------------------------
    | Cuenta de sistema (seeders y comandos)
    |--------------------------------------------------------------------------
    |
    | log.id_usuario es NOT NULL y apunta a public.usuario. Las escrituras que no
    | hace ninguna persona con sesión (seeders, comandos) necesitan un autor: este
    | uuid lo provee y UserSeeder siembra la fila correspondiente. No es un usuario
    | de la API. Solo lo lee App\Support\SystemActor (ver docs/architecture/usuario-actual.md).
    |
    */

    'usuario_prueba' => env('SCIEM_USUARIO_PRUEBA', '00000000-0000-4000-8000-000000000001'),

    /*
    |--------------------------------------------------------------------------
    | Zona horaria de los exámenes
    |--------------------------------------------------------------------------
    |
    | examen.fecha y examen.hora_inicio guardan la hora local del campus, sin
    | zona. La aplicación corre en UTC, así que "ahora" se calcula en esta zona
    | para decidir si un examen se programa en el pasado.
    |
    */

    'zona_horaria' => env('SCIEM_ZONA_HORARIA', 'America/La_Paz'),

    /*
    |--------------------------------------------------------------------------
    | Automatización del período vigente
    |--------------------------------------------------------------------------
    |
    | El despliegue (db:seed) siempre asegura los periodos 1, 2, 3 y 4 del año
    | anterior, actual y siguiente y activa el de hoy solo si ninguno está vigente.
    | Con esta opción activa, la tarea diaria además reemplaza el vigente cuando
    | su fecha de fin ya pasó; un periodo ampliado a mano se respeta.
    |
    */

    'periodo_automatico' => (bool) env('SCIEM_PERIODO_AUTOMATICO', false),

    /*
    |--------------------------------------------------------------------------
    | Almacén del control de ingreso
    |--------------------------------------------------------------------------
    |
    | Solo el snapshot temporal de control de ingreso utiliza Redis. El resto
    | de la aplicación conserva el almacén definido por CACHE_DRIVER.
    |
    */

    'entry_control_cache_store' => env('ENTRY_CONTROL_CACHE_STORE', 'redis'),
    'distribucion_suspendida_ttl_horas' => (int) env('SCIEM_DISTRIBUCION_SUSPENDIDA_TTL_HORAS', 24),

    /*
    |--------------------------------------------------------------------------
    | Código SIS de estudiante (carga de nómina)
    |--------------------------------------------------------------------------
    |
    | Los códigos SIS de estudiante son solo dígitos: 9 hoy, 8 antes del 2000. Esta
    | regla es solo de la nómina de estudiantes. Docentes y administradores tienen
    | códigos más cortos y alfanuméricos: no reutilizarla en el registro de cuentas.
    |
    */

    'estudiante_cod_sis' => [
        'min_length' => (int) env('SCIEM_ESTUDIANTE_COD_SIS_MIN', 8),
        'max_length' => (int) env('SCIEM_ESTUDIANTE_COD_SIS_MAX', 12),
    ],

    /*
    |--------------------------------------------------------------------------
    | Seguimiento de ingreso (HU-066)
    |--------------------------------------------------------------------------
    |
    | Estudiantes por página en la nómina del seguimiento. La interfaz lo lee de
    | la respuesta (meta.per_page), no lo duplica.
    |
    */

    'seguimiento_ingreso' => [
        'por_pagina' => (int) env('SCIEM_SEGUIMIENTO_INGRESO_POR_PAGINA', 50),
    ],

    /*
    |--------------------------------------------------------------------------
    | Horario de un examen: cierre automático y ampliación excepcional (HU-047)
    |--------------------------------------------------------------------------
    |
    | - margen_cierre_automatico_min: minutos de gracia que se suman al fin vigente de un examen EN_CURSO
    |   antes de que el sistema lo cierre solo.
    | - plazo_recuperacion_min: plazo, contado desde el fin programado, que conserva un examen que nunca se
    |   inició (sigue PROGRAMADO) para que el docente pueda iniciarlo tarde; vencido, el sistema lo cierra
    |   solo. Solo aplica a exámenes que no están EN_CURSO.
    | - opciones_ampliacion_min: minutos que el docente responsable puede ampliar, una sola vez por examen,
    |   desde el fin programado hasta antes del cierre automático. La interfaz lee esta lista de la
    |   respuesta (opciones_ampliacion), no la duplica.
    | - duracion_maxima_min: tope de la duración de un examen (menos de 24 horas), también con la ampliación.
    | - reciente_finalizado_horas: cuánto tiempo después de finalizar sigue un examen en el listado liviano
    |   de horarios (docente y auxiliar), para que sus pantallas abiertas vean el cierre.
    |
    */

    'examen_horario' => [
        'margen_cierre_automatico_min' => (int) env('SCIEM_EXAMEN_MARGEN_CIERRE_MIN', 10),
        'plazo_recuperacion_min' => (int) env('SCIEM_EXAMEN_PLAZO_RECUPERACION_MIN', 120),
        'opciones_ampliacion_min' => [10, 15, 20, 30],
        'duracion_maxima_min' => 1439,
        'reciente_finalizado_horas' => (int) env('SCIEM_EXAMEN_RECIENTE_FINALIZADO_HORAS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tope de filas de la nómina (carga CSV o XLSX)
    |--------------------------------------------------------------------------
    |
    | Máximo de filas de datos por archivo, sin contar el encabezado. Acota el
    | tiempo y la memoria de la lectura: un XLSX se carga entero en memoria y el
    | preview devuelve todas las filas. Un curso real tiene cientos de estudiantes.
    |
    */

    'nomina_max_filas' => (int) env('SCIEM_NOMINA_MAX_FILAS', 2000),

    /*
    |--------------------------------------------------------------------------
    | Subida de fotos y evidencias
    |--------------------------------------------------------------------------
    |
    | - max_photo_kb: peso máximo de cada archivo en la evidencia de un reporte, la foto de identidad y la imagen
    |   de rechazo de una rectificación (9216 KB = 9 MB). El frontend repite este valor en src/config/uploads.ts.
    |   PHP y Apache deben admitir una petición con max_report_files de este peso (deployment/docker).
    | - max_report_files: archivos por reporte; la tabla evidencia_reporte no admite más de 3.
    |
    */

    'uploads' => [
        'max_photo_kb' => (int) env('SCIEM_MAX_PHOTO_KB', 9216),
        'max_report_files' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Compresión de las fotos guardadas
    |--------------------------------------------------------------------------
    |
    | La evidencia de un reporte y la imagen de rechazo se reducen en el servidor antes de guardarse
    | (ImageCompressor); el comando sciem:comprimir-imagenes hace lo mismo con las ya guardadas. La foto de
    | identidad no usa estos valores: FacePhoto ya la recorta a 800 × 1000.
    |
    | - lado_max: píxeles del lado largo. El frontend repite el predeterminado en src/config/uploads.ts.
    | - calidad: calidad JPG, de 1 a 100.
    |
    */

    'imagenes' => [
        'lado_max' => (int) env('SCIEM_IMAGEN_LADO_MAX', 2048),
        'calidad' => (int) env('SCIEM_IMAGEN_CALIDAD', 82),
    ],

    /*
    |--------------------------------------------------------------------------
    | Discos de las evidencias de reportes
    |--------------------------------------------------------------------------
    |
    | reporte_estudiante.evidencia_public_id guarda la ruta relativa del archivo,
    | siempre dentro de evidencias/. La Central de Riesgo lo busca en estos discos,
    | en orden: primero el privado (storage/app, donde HU-042 guardará lo nuevo) y
    | luego el público (donde el seeder de prueba dejó los archivos). El archivo se
    | lee del disco y se sirve por la API: no depende de storage:link ni de APP_URL.
    |
    */

    'evidencia_discos' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SCIEM_EVIDENCIA_DISCOS', 'local,public'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Límites de peticiones por minuto (RNF-03)
    |--------------------------------------------------------------------------
    |
    | Los lee App\Providers\RouteServiceProvider. Con sesión se limita por usuario, no por IP: detrás
    | del NAT del campus todos los controladores comparten IP.
    |
    | - api:       acciones y consultas de un usuario autenticado.
    | - polling:   las consultas periódicas (/estado del control de ingreso y /en-curso), aparte
    |              para que no consuman la cuota de las acciones.
    | - guest:     peticiones sin sesión que pasan por el limiter `api`, por IP.
    | - login_account: intentos de inicio de sesión sobre un mismo código SIS desde una misma IP.
    | - login_ip:  intentos de inicio de sesión desde una IP, sea cual sea el código.
    | - identidad_ip / identidad_token: registro de identidad por enlace (HU-069), público. Por IP y por token.
    |
    */

    /*
    | Cookie de sesión (RNF-02). El token de Sanctum viaja en una cookie httpOnly, no en el JSON:
    | JavaScript no puede leerla. `secure` debe ser true en el servidor con HTTPS.
    */
    'sesion_cookie' => [
        'nombre' => env('SCIEM_SESION_COOKIE', 'sciem_token'),
        'secure' => (bool) env('SESSION_SECURE_COOKIE', false),
    ],

    'rate_limits' => [
        'api' => (int) env('SCIEM_RATE_API', 180),
        'polling' => (int) env('SCIEM_RATE_POLLING', 90),
        'guest' => (int) env('SCIEM_RATE_GUEST', 60),
        'login_account' => (int) env('SCIEM_RATE_LOGIN_ACCOUNT', 10),
        'login_ip' => (int) env('SCIEM_RATE_LOGIN_IP', 300),
        'identidad_ip' => (int) env('SCIEM_RATE_IDENTIDAD_IP', 120),
        'identidad_token' => (int) env('SCIEM_RATE_IDENTIDAD_TOKEN', 10),
        // Comparaciones de CI por cuenta operadora y examen, por minuto (CiComparisonLimiter).
        'ci_comparacion' => (int) env('SCIEM_RATE_CI_COMPARACION', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Acceso por función y rol
    |--------------------------------------------------------------------------
    |
    | ÚNICO lugar del backend que decide qué roles ejercen cada función
    | (UserRoleService::canUse). Cambiar el acceso de un rol es editar su lista aquí.
    |
    | DEBE mantenerse igual que ACCESS_BY_FEATURE en
    | frontend/src/features/auth/capabilities.ts: el menú y las rutas del cliente salen de ese
    | espejo, y capabilities.access.test.ts falla si los dos mapas difieren.
    |
    | El control de ingreso y los reportes de falta del Auxiliar son accesos propios del rol.
    | El seguimiento de ingreso (HU-066) tiene su propio permiso; el Invitado lo consulta con el mismo alcance
    | que el Docente (solo sus exámenes y sus grupos), porque también opera el ingreso.
    |
    | El Invitado (docente sin código SIS) ejerce la docencia, habilita auxiliares por examen,
    | toma incidencias y opera el ingreso; no consulta la Central de Riesgo, no gestiona
    | auxiliares de grupo, no reporta auxiliares, no acepta casos especiales y, mientras no haya una
    | decisión de producto, no invita a otros docentes. La bitácora (audit_log) la consulta solo el
    | Administrador. Rectificar un registro de la Central de Riesgo (risk_rectify, HU-062) también es solo
    | del Administrador: consultar la Central (risk_center) no lo concede. Confirmar o rechazar una solicitud
    | de rectificación (risk_rectify_confirm) es del docente que aprobó el reporte: como el Invitado también
    | aprueba reportes, lo ejerce igual que el Docente, aunque no consulte la Central.
    |
    */

    'access' => [
        'teaching'         => [Role::DOCENTE, Role::INVITADO],
        'exam_assistants'  => [Role::DOCENTE, Role::INVITADO],
        'incidents'        => [Role::DOCENTE, Role::INVITADO],
        'risk_center'      => [Role::ADMINISTRADOR, Role::DOCENTE],
        'group_assistants' => [Role::DOCENTE],
        'report_assistant' => [Role::DOCENTE],
        'special_cases'    => [Role::DOCENTE],
        'invite_teachers'  => [Role::DOCENTE],
        'audit_log'        => [Role::ADMINISTRADOR],
        'risk_rectify'     => [Role::ADMINISTRADOR],
        'risk_rectify_confirm' => [Role::DOCENTE, Role::INVITADO],
        'exam_timer'       => [Role::DOCENTE, Role::INVITADO],
        'eligible_list'    => [Role::DOCENTE, Role::INVITADO],
        'room_distribution' => [Role::DOCENTE, Role::INVITADO],
        'temporary_assistants' => [Role::DOCENTE, Role::INVITADO],
        'exam_attendance' => [Role::DOCENTE, Role::INVITADO, Role::AUXILIAR, Role::AUXILIAR_TEMPORAL],
        'exam_extension' => [Role::DOCENTE, Role::INVITADO],
        'exam_schedule' => [Role::DOCENTE, Role::INVITADO],
        'assistant_schedule' => [Role::AUXILIAR, Role::AUXILIAR_TEMPORAL],
        'assistant_groups' => [Role::AUXILIAR],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pantallas (ui) que habilita cada permiso (RNF-01)
    |--------------------------------------------------------------------------
    |
    | Registro histórico, no deciden el acceso: RolePermissionSeeder lleva estos mapas a las tablas
    | permiso, permiso_rol, ui y ui_permiso, y /yo los devuelve en `navegacion`.
    |
    | - capacidades: las pantallas de cada función de `access` (un permiso por función).
    | - permisos_propios: lo que un rol puede por sí mismo, fuera de `access` (el Administrador gestiona
    |   cuentas; el Auxiliar opera el ingreso). Cada clave es un permiso con su rol y sus pantallas.
    |
    | DEBEN mantenerse iguales que CAPABILITIES_BY_FEATURE y ROLE_OWN_CAPABILITIES de
    | frontend/src/features/auth/capabilities.ts: capabilities.access.test.ts falla si difieren.
    |
    */

    'capacidades' => [
        'teaching' => [
            'grupos.gestionar',
            'examenes.gestionar',
            'ingreso.operar',
            'incidencias.registrar',
            'beneficios.registrar',
        ],
        'exam_assistants' => ['auxiliares.examen'],
        'incidents' => ['incidencias.revisar'],
        'risk_center' => ['riesgo.consultar'],
        'group_assistants' => ['auxiliares.gestionar'],
        'report_assistant' => ['auxiliares.reportar'],
        'special_cases' => ['casos-especiales.gestionar'],
        'invite_teachers' => ['docentes.invitar'],
        'audit_log' => ['bitacora.consultar'],
        'risk_rectify' => ['riesgo.rectificar'],
        'risk_rectify_confirm' => ['riesgo.confirmar_rectificacion'],
        'exam_timer' => ['examenes.controlar-tiempo'],
        'eligible_list' => ['examenes.cargar-habilitados'],
        'room_distribution' => ['examenes.distribuir-habilitados'],
        'temporary_assistants' => ['auxiliares.temporales'],
        'exam_attendance' => ['examenes.consultar-seguimiento-ingreso'],
        'exam_extension' => ['examenes.ampliar-horario'],
        'exam_schedule' => ['examenes.consultar-horario'],
        'assistant_schedule' => ['asignaciones.horario'],
        // «Mis grupos» de solo lectura: su pantalla es la capacidad propia del Auxiliar, asignaciones.consultar.
        'assistant_groups' => [],
    ],

    'permisos_propios' => [
        'own_auxiliar' => [
            'rol' => Role::AUXILIAR,
            'capacidades' => [
                'ingreso.operar',
                'incidencias.registrar',
                'beneficios.registrar',
                'asignaciones.consultar',
                'ingreso.puerta',
            ],
        ],
        'own_auxiliar_temporal' => [
            'rol' => Role::AUXILIAR_TEMPORAL,
            'capacidades' => ['ingreso.operar', 'incidencias.registrar', 'beneficios.registrar', 'ingreso.puerta'],
        ],
        'own_administrador' => [
            'rol' => Role::ADMINISTRADOR,
            'capacidades' => ['administracion.gestionar'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rectificación de la Central de Riesgo (HU-062)
    |--------------------------------------------------------------------------
    |
    | - dias_vencimiento: días que tiene el docente para responder una solicitud de rectificación. Se
    |   cuentan desde que se envía; pasado ese plazo la solicitud queda VENCIDA y el registro sigue en la Central.
    | - dias_docente_inactivo: días que deben pasar desde que el docente aprobador dejó de estar activo para que
    |   el Administrador rectifique sus registros sin su confirmación (180 días, aproximadamente un semestre).
    |
    */

    'rectificacion' => [
        'dias_vencimiento' => (int) env('SCIEM_RECTIFICACION_DIAS_VENCIMIENTO', 7),
        'dias_docente_inactivo' => (int) env('SCIEM_RECTIFICACION_DIAS_DOCENTE_INACTIVO', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Registro de identidad estudiantil (HU-070 envía el enlace; HU-069 lo usa)
    |--------------------------------------------------------------------------
    |
    | - enlace_dias: vigencia del enlace desde que sale el correo. Regla fija: el docente no la cambia.
    | - frontend_url: dirección de la página del frontend que va en el correo (sin barra final).
    | - dominio_correo: el destino es correo_institucional o, si no es válido, cod_sis@dominio.
    | - correos_por_minuto / correos_por_dia: tope del planificador (Gmail limita los envíos por día).
    | - revision_minutos: un envío cortado hace más de estos minutos pasa a REQUIERE_REVISION.
    |
    */

    'registro_identidad' => [
        'enlace_dias' => 7,
        'frontend_url' => rtrim((string) env('SCIEM_FRONTEND_URL', 'http://localhost:5173'), '/'),
        'dominio_correo' => (string) env('SCIEM_IDENTIDAD_DOMINIO_CORREO', 'est.umss.edu'),
        'correos_por_minuto' => (int) env('SCIEM_IDENTIDAD_MAIL_POR_MINUTO', 3),
        'correos_por_dia' => (int) env('SCIEM_IDENTIDAD_MAIL_POR_DIA', 200),
        'revision_minutos' => (int) env('SCIEM_IDENTIDAD_MAIL_REVISION_MINUTOS', 10),

        // HU-069: límites de la foto, revisados en el servidor (FacePhoto). El peso (uploads.max_photo_kb) lo
        // valida StoreIdentityRegistrationRequest. max_pixeles evita agotar la memoria al abrir la imagen.
        'foto' => [
            'min_ancho' => (int) env('SCIEM_IDENTIDAD_FOTO_MIN_ANCHO', 240),
            'min_alto' => (int) env('SCIEM_IDENTIDAD_FOTO_MIN_ALTO', 300),
            'max_pixeles' => (int) env('SCIEM_IDENTIDAD_FOTO_MAX_PIXELES', 20000000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Auxiliares temporales de un examen (HU-067)
    |--------------------------------------------------------------------------
    |
    | El docente dueño de un examen crea una cuenta que solo sirve en ese examen y se vence al terminar el día
    | del examen (hora_fin, en la zona horaria de zona_horaria). Nunca se borra ni se reactiva.
    |
    | - prefijo, numero_minimo y numero_maximo: el código de ingreso (TMP seguido de 4 dígitos). El prefijo queda
    |   reservado: ninguna otra cuenta puede registrarse con él.
    | - longitud_contrasenia y alfabeto_contrasenia: la contraseña se genera con estos símbolos, sin los que se
    |   confunden al leerlos (0/O, 1/l/I).
    | - dominio_correo: usuario.correo es obligatorio y único; la cuenta recibe uno sintético en un dominio
    |   reservado que no existe (.invalid), así que nunca se envía nada a esa dirección.
    | - patron_telefono: formato del teléfono opcional (dígitos, espacios y + ( ) -).
    | - hora_fin: hora local del campus en que vence la cuenta, el día del examen.
    | - etiquetas_motivo_fin: cómo se nombra el cierre de la cuenta en pantalla.
    |
    */

    'auxiliar_temporal' => [
        'prefijo' => env('SCIEM_AUXILIAR_TEMPORAL_PREFIJO', 'TMP'),
        'numero_minimo' => 1000,
        'numero_maximo' => 9999,
        'longitud_contrasenia' => 10,
        'alfabeto_contrasenia' => 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789',
        'dominio_correo' => env('SCIEM_AUXILIAR_TEMPORAL_DOMINIO_CORREO', 'temporal.sciem.invalid'),
        'patron_telefono' => '/^[0-9+() -]{6,20}$/',
        'patron_nombre' => "/^[\p{L}][\p{L} .'-]*$/u",
        'maximo_nombre' => 50,
        'maximo_apellidos' => 60,
        'hora_fin' => '23:59:59',
        'etiquetas_motivo_fin' => [
            'DESACTIVADO' => 'Desactivado por el docente',
            'VENCIDO' => 'Venció al terminar el día del examen',
            'EXAMEN_CANCELADO' => 'Examen cancelado',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuentas de sistema que nunca pueden iniciar sesión
    |--------------------------------------------------------------------------
    |
    | Códigos (separados por comas) de las cuentas que firman la bitácora de las automatizaciones.
    | AuthService las rechaza con el mismo mensaje genérico que una contraseña incorrecta,
    | aunque la contraseña sea la correcta y sea cual sea su rol. Ver App\Support\SystemAccounts.
    |
    | La cuenta que siembra UserSeeder está siempre: SCIEM_CUENTAS_SISTEMA solo agrega códigos.
    |
    */

    'cuentas_sistema' => array_values(array_unique(array_filter(array_map(
        'trim',
        array_merge(
            [SystemAccounts::SEEDED_CODE],
            explode(',', (string) env('SCIEM_CUENTAS_SISTEMA', ''))
        )
    )))),

    /*
    |--------------------------------------------------------------------------
    | Catálogo de ambientes
    |--------------------------------------------------------------------------
    |
    | - por_pagina: filas por página del listado de «Registrar ambiente». Lo fija el servidor, no el cliente.
    |
    */

    'ambientes' => [
        'por_pagina' => (int) env('SCIEM_AMBIENTES_POR_PAGINA', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Consulta de la bitácora (HU-015)
    |--------------------------------------------------------------------------
    |
    | Solo lectura sobre la tabla log. Nada de esto cambia cómo se escribe:
    |
    | - por_pagina: filas por página (fijo, no lo elige el cliente).
    | - modulos: módulos del filtro, en el orden en que se ofrecen. «otros» no se declara: es todo lo
    |   que no esté en `tablas`.
    | - tablas: cada tabla_afectada que hoy se registra, con su módulo, cómo se nombra el registro y
    |   las claves que lo identifican (la primera es la principal). `persona` resuelve esa clave a
    |   «Nombre (SIS)».
    | - etiquetas_accion: texto del filtro y de la lista; un código ausente se muestra tal cual.
    | - etiquetas_campo: nombre legible de los campos del detalle; si falta se deduce del nombre.
    | - acciones_sistema_visibles: lo único que firmado por una cuenta de sistema (cuentas_sistema) se muestra:
    |   las automatizaciones. Cada par es una operación y, si se indica, su tabla. Todo lo demás que firme la
    |   cuenta de sistema (seeders, alta del primer administrador) queda oculto en la lista, el detalle y los
    |   reportes. Ver App\Support\Audit\SystemAuditVisibility.
    | - campos_ocultos: nunca se devuelven (ver App\Support\Audit\AuditLogSanitizer). Se comparan sin
    |   distinguir mayúsculas ni separadores (rememberToken = remember_token). `fragmentos` oculta
    |   cualquier campo que los contenga; `exactos` solo ese nombre; `excepciones` son indicadores
    |   booleanos que contienen un fragmento pero no guardan ningún secreto.
    |
    */

    'bitacora' => [
        'por_pagina' => 50,

        'acciones_sistema_visibles' => [
            ['accion' => 'VENCER_AUXILIAR_TEMPORAL', 'tabla' => 'auxiliar_temporal'],
            ['accion' => 'MODIFICAR', 'tabla' => 'gestion_periodo'],
        ],

        'modulos' => [
            'cuentas' => 'Cuentas',
            'roles' => 'Roles',
            'grupos' => 'Grupos',
            'catalogo' => 'Catálogo académico',
            'ambientes' => 'Ambientes',
            'examenes' => 'Exámenes',
            'auxiliares' => 'Auxiliares',
            'ingreso' => 'Control de ingreso',
            'incidencias' => 'Incidencias',
            'beneficios' => 'Beneficios',
            'central_riesgo' => 'Central de riesgo',
        ],

        'tablas' => [
            'usuario' => [
                'modulo' => 'cuentas', 'etiqueta' => 'Cuenta', 'claves' => ['id_usuario'], 'persona' => true,
            ],
            'usuario_rol' => [
                'modulo' => 'roles', 'etiqueta' => 'Rol de cuenta', 'claves' => ['id_usuario'], 'persona' => true,
            ],
            'permiso' => ['modulo' => 'roles', 'etiqueta' => 'Permiso', 'claves' => ['nombre_permiso']],
            'permiso_rol' => ['modulo' => 'roles', 'etiqueta' => 'Permiso de rol', 'claves' => ['permiso', 'rol']],
            'ui' => ['modulo' => 'roles', 'etiqueta' => 'Pantalla', 'claves' => ['nombre_ui']],
            'ui_permiso' => ['modulo' => 'roles', 'etiqueta' => 'Pantalla de permiso', 'claves' => ['ui', 'permiso']],
            'sesion' => [
                'modulo' => 'cuentas', 'etiqueta' => 'Sesión', 'claves' => ['id_sesion'], 'persona' => true,
            ],
            'grupo' => ['modulo' => 'grupos', 'etiqueta' => 'Grupo', 'claves' => ['id_grupo']],
            'grupo_estudiante' => ['modulo' => 'grupos', 'etiqueta' => 'Nómina de grupo', 'claves' => ['id_grupo']],
            'materia_carrera' => [
                'modulo' => 'catalogo', 'etiqueta' => 'Materia de carrera', 'claves' => ['id_materia', 'id_carrera'],
            ],
            'oferta_academica' => [
                'modulo' => 'catalogo', 'etiqueta' => 'Oferta académica', 'claves' => ['id_materia', 'id_carrera'],
            ],
            'ambiente' => ['modulo' => 'ambientes', 'etiqueta' => 'Ambiente', 'claves' => ['id_ambiente']],
            'examen' => ['modulo' => 'examenes', 'etiqueta' => 'Examen', 'claves' => ['id_examen']],
            'grupo_auxiliar' => [
                'modulo' => 'auxiliares', 'etiqueta' => 'Auxiliar de grupo', 'claves' => ['id_grupo'],
            ],
            'examen_auxiliar' => [
                'modulo' => 'auxiliares', 'etiqueta' => 'Auxiliar de examen', 'claves' => ['id_examen'],
            ],
            'auxiliar_temporal' => [
                'modulo' => 'auxiliares', 'etiqueta' => 'Auxiliar temporal', 'claves' => ['id_examen'],
            ],
            'examen_estudiante' => [
                'modulo' => 'ingreso',
                'etiqueta' => 'Ingreso de estudiante',
                'claves' => ['id_examen', 'id_estudiante'],
            ],
            'intento_ingreso' => [
                'modulo' => 'ingreso', 'etiqueta' => 'Intento de ingreso', 'claves' => ['id_intento'],
            ],
            'solicitud_ingreso_retraso' => [
                'modulo' => 'ingreso', 'etiqueta' => 'Solicitud de ingreso con retraso', 'claves' => ['id_solicitud'],
            ],
            'reporte_estudiante' => [
                'modulo' => 'incidencias', 'etiqueta' => 'Reporte de falta', 'claves' => ['id_reporte_est'],
            ],
            'estudiante_beneficio' => [
                'modulo' => 'beneficios', 'etiqueta' => 'Estudiante con beneficio', 'claves' => ['id_beneficio'],
            ],
            'central_riesgo' => [
                'modulo' => 'central_riesgo', 'etiqueta' => 'Registro de la Central de Riesgo',
                'claves' => ['id_cr_estudiante'],
            ],
            'invitacion_examen' => [
                'modulo' => 'examenes', 'etiqueta' => 'Invitación a examen', 'claves' => ['id_invitacion'],
            ],
            'identidad_estudiante' => [
                'modulo' => 'grupos', 'etiqueta' => 'Identidad del estudiante', 'claves' => ['id_estudiante'],
            ],
            'enlace_registro_identidad' => [
                'modulo' => 'grupos', 'etiqueta' => 'Enlaces de registro de identidad', 'claves' => ['id_grupo'],
            ],
            'solicitud_rectificacion' => [
                'modulo' => 'central_riesgo', 'etiqueta' => 'Solicitud de rectificación',
                'claves' => ['id_solicitud_rect'],
            ],
        ],

        'etiquetas_accion' => [
            'CREAR' => 'Crear',
            'MODIFICAR' => 'Modificar',
            'DESHABILITAR' => 'Deshabilitar',
            'HABILITAR' => 'Habilitar',
            'DESHABILITAR_CUENTA' => 'Deshabilitar cuenta',
            'HABILITAR_CUENTA' => 'Habilitar cuenta',
            'RESTABLECER_CONTRASENIA' => 'Restablecer contraseña',
            'ASIGNAR_ROL' => 'Asignar rol',
            'CANCELAR' => 'Cancelar',
            'INICIAR' => 'Iniciar',
            'FINALIZAR' => 'Finalizar',
            'INICIO_SESION_FALLIDO' => 'Inicio de sesión fallido',
            'ANADIR_AUXILIAR_GRUPO' => 'Añadir auxiliar a grupo',
            'HABILITAR_AUXILIAR_EXAMEN' => 'Habilitar auxiliar en examen',
            'QUITAR_AUXILIAR_GRUPO' => 'Quitar auxiliar de grupo',
            'QUITAR_AUXILIAR_EXAMEN' => 'Quitar auxiliar de examen',
            'APROBAR_REPORTE' => 'Aprobar reporte',
            'RECHAZAR_REPORTE' => 'Rechazar reporte',
            'SOLICITAR_INGRESO_RETRASO' => 'Solicitar ingreso con retraso',
            'AUTORIZAR_INGRESO_RETRASO' => 'Autorizar ingreso con retraso',
            'RECHAZAR_INGRESO_RETRASO' => 'Rechazar ingreso con retraso',
            'REGISTRAR_INGRESO_RETRASO' => 'Registrar ingreso con retraso',
            'EXPULSAR_ESTUDIANTE' => 'Retirar estudiante',
            'REGISTRAR_ESTUDIANTE_EXCEPCIONAL' => 'Registrar estudiante excepcional',
            'REGISTRAR_ESTUDIANTE_BENEFICIO' => 'Registrar estudiante con beneficio',
            'RECTIFICAR_REGISTRO' => 'Rectificar registro',
            'SOLICITAR_RECTIFICACION' => 'Solicitar rectificación',
            'ACEPTAR_RECTIFICACION' => 'Aceptar rectificación',
            'RECHAZAR_RECTIFICACION' => 'Rechazar rectificación',
            'RECTIFICAR_SIN_CONFIRMACION' => 'Rectificar sin confirmación',
            'GUARDAR_HABILITADOS' => 'Guardar habilitados',
            'INVITAR_COLABORADOR' => 'Invitar colaborador',
            'ACEPTAR_INVITACION' => 'Aceptar invitación',
            'RECHAZAR_INVITACION' => 'Rechazar invitación',
            'INICIAR_CRONOMETRO' => 'Iniciar cronómetro',
            'AJUSTAR_CRONOMETRO' => 'Ajustar cronómetro',
            'AMPLIAR_HORARIO_EXAMEN' => 'Ampliar horario de examen',
            'GUARDAR_DISTRIBUCION' => 'Guardar distribución',
            'DEJAR_USAR_DISTRIBUCION' => 'Dejar de usar distribución',
            'INGRESO_CON_AVISO_AMBIENTE' => 'Ingreso con aviso de ambiente',
            'CREAR_AUXILIAR_TEMPORAL' => 'Crear auxiliar temporal',
            'REGENERAR_CLAVE_AUXILIAR_TEMPORAL' => 'Regenerar contraseña de auxiliar temporal',
            'DESACTIVAR_AUXILIAR_TEMPORAL' => 'Desactivar auxiliar temporal',
            'VENCER_AUXILIAR_TEMPORAL' => 'Vencer auxiliar temporal',
            'DESVINCULAR_MATERIA_CARRERA' => 'Desvincular materia de carrera',
            'REACTIVAR_MATERIA_CARRERA' => 'Reactivar materia de carrera',
            'INICIO_SESION' => 'Inicio de sesión',
            'CIERRE_SESION' => 'Cierre de sesión',
        ],

        'etiquetas_campo' => [
            'cronometro_iniciado_en' => 'Inicio del cronómetro',
            'cronometro_vence_en' => 'Vencimiento del cronómetro',
            'ajuste_minutos' => 'Ajuste del cronómetro (minutos)',
            'num_grupo' => 'Número de grupo',
            'id_gestion_periodo' => 'Gestión y período',
            'estado' => 'Estado',
            'fecha_deshabilitacion' => 'Fecha de deshabilitación',
            'estado_ingreso' => 'Estado de ingreso',
            'nro_aula' => 'Número de aula',
            'cod_sis' => 'Código SIS',
            'correo' => 'Correo',
            'debe_cambiar_contrasenia' => 'Debe cambiar la contraseña',
            'contrasenia_cambiada' => 'Contraseña cambiada',
            'tipo_inicio' => 'Tipo de inicio',
            'tipo_finalizacion' => 'Tipo de finalización',
            'inicio_real_en' => 'Inicio real',
            'ip' => 'Dirección IP',
            'ip_direccion' => 'Dirección IP',
            'agente' => 'Navegador o dispositivo',
            'hora_salida' => 'Hora de salida',
            'motivo_salida' => 'Motivo de salida',
            'motivo' => 'Motivo',
            'rectificado_en' => 'Fecha de rectificación',
            'id_usuario_rectificador' => 'Administrador que rectificó',
            'motivo_rectificacion' => 'Motivo de la rectificación',
            'id_usuario_confirmador' => 'Docente que confirmó',
            'id_usuario_docente' => 'Docente aprobador',
            'id_usuario_docente_inactivo' => 'Docente inactivo',
            'inactivo_desde' => 'Docente inactivo desde',
            'fuente_inactividad' => 'Origen de la fecha de inactividad',
            'motivo_solicitud' => 'Motivo de la solicitud',
            'motivo_rechazo' => 'Motivo del rechazo',
            'fecha_solicitud' => 'Fecha de la solicitud',
            'vence_en' => 'Vencimiento de la solicitud',
            'fecha_respuesta' => 'Fecha de respuesta',
            'permite_agregar_grupos' => 'Puede agregar sus grupos',
            'fecha_sin_efecto' => 'Fecha en que quedó sin efecto',
            'encolados' => 'Enlaces en cola',
            'reintentos' => 'Reenvíos',
            'omitidos_registrados' => 'Omitidos por estar registrados',
            'omitidos_vigentes' => 'Omitidos por tener enlace vigente',
            'ci_registrado' => 'CI registrado',
            'foto_registrada' => 'Foto registrada',
            'id_enlace' => 'Enlace de registro',
            'origen' => 'Origen',
            'ampliado_por' => 'Docente que amplió el horario',
            'ampliado_en' => 'Fecha y hora de la ampliación',
            'minutos_adicionales' => 'Minutos adicionales',
            'fin_vigente_antes_en' => 'Fin vigente antes de la ampliación',
            'fin_vigente_en' => 'Fin vigente después de la ampliación',
            'fin_real_en' => 'Fin real',
            'cantidad_fotos' => 'Archivos de evidencia',
        ],

        'campos_ocultos' => [
            'fragmentos' => [
                'contrasenia', 'contrasena', 'password', 'passwd', 'token', 'secret', 'apikey', 'remember',
            ],
            'exactos' => [
                'evidencia_url', 'evidencia_public_id', 'ci_cifrado', 'ci_hmac', 'foto_ruta', 'foto_miniatura_ruta',
            ],
            'excepciones' => ['debe_cambiar_contrasenia', 'contrasenia_cambiada', 'contrasenia_restablecida'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | CI cifrado (RNF de CI cifrado, usado por HU-069 y el control de ingreso)
    |--------------------------------------------------------------------------
    |
    | El CI nunca se guarda en claro: se guarda cifrado (reversible, para mostrarlo después de una
    | comparación que coincide) y con una huella HMAC (para la igualdad exacta). Cada operación tiene su
    | clave, de 32 bytes, distinta de la otra y de APP_KEY, solo en el .env del servidor. Se generan con
    | php artisan sciem:claves-ci. Cambiarlas invalida los CI guardados (docs/security/ci-cifrado.md).
    |
    | Fuera de pruebas la aplicación revisa las claves al arrancar. comandos_sin_claves son los comandos de
    | artisan que pueden correr sin ellas (generarlas, instalar dependencias, respaldar o restaurar).
    |
    */

    'identidad' => [
        'ci_hmac_clave' => (string) env('SCIEM_CI_HMAC_CLAVE', ''),
        'ci_cifrado_clave' => (string) env('SCIEM_CI_CIFRADO_CLAVE', ''),
        'comandos_sin_claves' => [
            '', 'sciem:claves-ci', 'sciem:verificar-claves-ci', 'sciem:respaldar', 'sciem:restaurar',
            'key:generate', 'package:discover', 'config:cache', 'config:clear', 'cache:clear', 'view:clear',
            'route:clear', 'optimize:clear', 'storage:link', 'vendor:publish', 'list', 'help', '--version',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Respaldo y restauración de la base
    |--------------------------------------------------------------------------
    |
    | sciem:respaldar guarda un pg_dump (formato custom, solo el esquema public) en `directorio` y deja
    | solo los `retencion` más recientes; sciem:restaurar lo vuelve a cargar. Ver
    | docs/database/respaldo-y-restauracion.md.
    |
    | - directorio: dónde se guardan. Vacío = storage/app/respaldos. En producción, una unidad persistente
    |   fuera de la carpeta del despliegue; nunca dentro de un repositorio de git.
    | - pg_dump / pg_restore: ruta de los binarios. Su versión debe ser igual o mayor que la del servidor.
    | - diario: si el planificador ejecuta el respaldo todos los días a la `hora` de La Paz. Apagado por
    |   defecto: solo se enciende en la máquina que respalda la base (el servidor de producción).
    | - restaurar_permitido: sciem:restaurar reemplaza los datos y por defecto se niega a ejecutarse. Se
    |   pone true solo mientras se restaura y se devuelve a false al terminar.
    | - timeout: segundos máximos de cada pg_dump o pg_restore.
    |
    */

    'respaldo' => [
        'directorio' => env('SCIEM_RESPALDO_DIRECTORIO') ?: storage_path('app/respaldos'),
        'retencion' => (int) env('SCIEM_RESPALDO_RETENCION', 7),
        'pg_dump' => env('SCIEM_PG_DUMP', 'pg_dump'),
        'pg_restore' => env('SCIEM_PG_RESTORE', 'pg_restore'),
        'diario' => (bool) env('SCIEM_RESPALDO_DIARIO', false),
        'hora' => env('SCIEM_RESPALDO_HORA', '03:15'),
        'restaurar_permitido' => (bool) env('SCIEM_RESTAURAR_PERMITIDO', false),
        'timeout' => (int) env('SCIEM_RESPALDO_TIMEOUT', 1800),
    ],

    /*
    |--------------------------------------------------------------------------
    | Proxies confiables
    |--------------------------------------------------------------------------
    |
    | Los lee App\Http\Middleware\TrustProxies. Detrás de un proxy inverso (HTTPS institucional), Laravel
    | ve la IP del proxy en cada petición: los límites por IP (RNF-03), la bitácora y las URL HTTPS salen
    | mal. Con el proxy declarado aquí, Laravel toma la IP real y el esquema de X-Forwarded-For y
    | X-Forwarded-Proto.
    |
    | - Vacío (por defecto): no confía en ningún proxy; para acceso directo, sin proxy.
    | - IP o rangos separados por coma (10.0.0.5,172.16.0.0/12): solo esos proxies.
    | - '*': cualquiera que se conecte. Solo si Apache NO es accesible directamente desde la red (por
    |   ejemplo, publicado en 127.0.0.1 detrás de un proxy en el mismo servidor): si no, un cliente podría
    |   falsificar su IP con X-Forwarded-For.
    |
    */

    'proxies_confiables' => env('SCIEM_PROXIES_CONFIABLES', ''),

];
