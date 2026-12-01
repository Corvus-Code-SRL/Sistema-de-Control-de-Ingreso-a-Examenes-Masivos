<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Esquema único de SCIEM: carga database/schema/sciem_creacion.sql y después sciem_datos_catalogo.sql.
 *
 * Reemplaza a las 43 migraciones anteriores (REPLACED_MIGRATIONS). Según el estado de la base:
 * - Sin ningún objeto propio de la aplicación: carga los dos scripts.
 * - Con esquema y las 43 migraciones registradas: no hace nada, ya tiene este mismo esquema.
 * - Cualquier otro caso (atrasada, parcial o creada sin migraciones): aborta sin cambiar nada.
 *
 * Los scripts deben conservarse en LF: con CRLF cambiaría el cuerpo de las funciones y triggers.
 */
class CreateConsolidatedSchema extends Migration
{
    private const SCHEMA_SCRIPT = 'schema/sciem_creacion.sql';

    private const DATA_SCRIPT = 'schema/sciem_datos_catalogo.sql';

    /** Migraciones que este esquema reemplaza, tal como figuran en la tabla `migrations` de una base al día. */
    public const REPLACED_MIGRATIONS = [
        '2019_08_19_000000_create_failed_jobs_table',
        '2019_12_14_000001_create_personal_access_tokens_table',
        '2026_09_25_000000_create_baseline_schema',
        '2026_09_29_000001_add_student_entry_audit_and_attempts',
        '2026_10_02_000000_adapt_personal_access_tokens_for_uuid_users',
        '2026_10_04_000000_delete_legacy_accion_rows',
        '2026_10_11_000000_disable_system_account_login',
        '2026_10_11_000001_add_debe_cambiar_contrasenia_to_usuario',
        '2026_10_11_000002_widen_usuario_apellidos',
        '2026_10_12_000001_normalize_gestion_and_periodo',
        '2026_10_12_000002_create_oferta_academica',
        '2026_10_12_000003_rename_activo_to_vigente',
        '2026_10_13_000001_add_foto_url_to_estudiante',
        '2026_10_15_000000_prepare_risk_center_foundation',
        '2026_10_19_213704_backfill_examen_estudiante_finalizados',
        '2026_10_27_003359_create_situacion_examen_table',
        '2026_10_28_124733_add_lifecycle_fields_to_examen',
        '2026_10_30_000000_add_unique_upper_cod_sis_index_to_usuario',
        '2026_10_30_220000_add_in_progress_fields_to_reporte_estudiante',
        '2026_10_31_005836_create_solicitud_ingreso_retraso_table',
        '2026_11_06_000001_create_grupo_oferta_and_add_carrera_to_grupo_estudiante',
        '2026_11_07_000000_remove_exam_opening_upper_limit',
        '2026_11_14_000000_add_rectification_to_central_riesgo',
        '2026_11_16_000000_add_entry_control_timestamps_to_examen',
        '2026_11_16_000000_add_sin_efecto_to_estado_invitacion',
        '2026_11_16_000001_prepare_invitacion_examen_for_collaborators',
        '2026_11_17_000000_retire_estado_en_ingreso_examen',
        '2026_11_17_000001_add_lista_por_grupo_to_invitacion_examen',
        '2026_11_17_000002_add_excepcional_to_examen_estudiante',
        '2026_11_17_120000_add_cronometro_to_examen',
        '2026_11_18_000000_create_distribucion_ambiente_table',
        '2026_11_19_000000_tune_autovacuum_on_high_write_tables',
        '2026_11_21_000000_create_solicitud_rectificacion',
        '2026_11_23_000000_add_optional_distribution_tracking',
        '2026_11_26_000001_add_vigencia_to_permiso_rol',
        '2026_11_28_000000_create_auxiliar_temporal',
        '2026_11_28_000001_create_enlace_registro_identidad',
        '2026_11_28_000002_create_identidad_estudiante',
        '2026_11_28_000004_add_exam_extension_minutes',
        '2026_11_29_000001_add_ci_hmac_columns',
        '2026_11_29_000002_drop_plain_ci_columns',
        '2026_11_30_000001_rebuild_sesion_registry',
        '2026_11_30_000002_add_id_sesion_to_log',
    ];

    public function up(): void
    {
        if ($this->applicationObjectCount() === 0) {
            DB::unprepared(file_get_contents(database_path(self::SCHEMA_SCRIPT)));
            DB::unprepared(file_get_contents(database_path(self::DATA_SCRIPT)));

            return;
        }

        $missing = array_values(array_diff(self::REPLACED_MIGRATIONS, $this->appliedMigrations()));

        if ($missing !== []) {
            throw new RuntimeException($this->inconsistentBaseMessage($missing));
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'La migración del esquema único no es reversible: revertirla borraría todo el esquema y sus datos.'
        );
    }

    /**
     * Objetos del esquema public que no son de la tabla `migrations` ni de una extensión: relaciones (tablas,
     * índices, secuencias, vistas), tipos (incluidos los enum) y funciones. La tabla `migrations` ya existe cuando
     * Laravel ejecuta esta migración, por eso se descartan también su índice, su secuencia y sus tipos de fila.
     */
    private function applicationObjectCount(): int
    {
        return (int) DB::selectOne(<<<'SQL'
            WITH tracking AS (
                SELECT to_regclass('public.migrations') AS oid
            ),
            tracking_relations AS (
                SELECT oid FROM tracking WHERE oid IS NOT NULL
                UNION
                SELECT i.indexrelid FROM pg_index i JOIN tracking t ON i.indrelid = t.oid
                UNION
                SELECT d.objid FROM pg_depend d JOIN tracking t ON d.refobjid = t.oid
                 WHERE d.classid = 'pg_class'::regclass AND d.deptype = 'a'
            ),
            tracking_types AS (
                SELECT ty.oid FROM pg_type ty WHERE ty.typrelid IN (SELECT oid FROM tracking_relations)
            )
            SELECT
                (SELECT count(*) FROM pg_class c
                  WHERE c.relnamespace = 'public'::regnamespace
                    AND c.oid NOT IN (SELECT oid FROM tracking_relations)
                    AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.deptype = 'e'
                                       AND d.classid = 'pg_class'::regclass AND d.objid = c.oid))
              + (SELECT count(*) FROM pg_type ty
                  WHERE ty.typnamespace = 'public'::regnamespace
                    AND ty.typrelid = 0
                    AND ty.typelem NOT IN (SELECT oid FROM tracking_types)
                    AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.deptype = 'e'
                                       AND d.classid = 'pg_type'::regclass AND d.objid = ty.oid))
              + (SELECT count(*) FROM pg_proc p
                  WHERE p.pronamespace = 'public'::regnamespace
                    AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.deptype = 'e'
                                       AND d.classid = 'pg_proc'::regclass AND d.objid = p.oid)) AS total
        SQL)->total;
    }

    /** @return string[] */
    private function appliedMigrations(): array
    {
        return DB::table('migrations')->pluck('migration')->all();
    }

    /** @param string[] $missing */
    private function inconsistentBaseMessage(array $missing): string
    {
        return sprintf(
            'No se cargó el esquema y no se cambió nada: la base ya tiene objetos de SCIEM pero la tabla '
            . '`migrations` no registra %d de las %d migraciones que este esquema reemplaza (la primera que falta '
            . 'es %s). Una base atrasada, parcial o creada sin migraciones no se actualiza desde aquí. En una base '
            . 'LOCAL de desarrollo, recréela vacía (docs/database/migracion-base.md). En una base compartida o de '
            . 'producción no la recree: llévela primero al día con la versión anterior del código.',
            count($missing),
            count(self::REPLACED_MIGRATIONS),
            $missing[0]
        );
    }
}
