<?php

use App\Support\Database\CiFingerprintBackfill;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiKeyring;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CI solo como huella (RNF de CI cifrado), paso 1: agrega las columnas y convierte lo que ya existe.
 *
 * El CI de un estudiante se usa en otras plataformas de la universidad como contraseña, así que no se guarda ni
 * viaja en claro. Aquí se agregan ci_hmac (estudiante, postulante, auxiliar_temporal) y, en intento_ingreso,
 * ci_hmac_presentado y ci_coincide (nunca el texto). Las columnas en claro se quitan en la migración siguiente.
 *
 * Corre en una sola transacción (PostgreSQL, valor por defecto de Laravel): si se detiene por falta de claves, un CI
 * con formato inválido o duplicados, se revierte todo y la base queda como estaba. Aun así es idempotente (las
 * columnas y los índices se crean solo si faltan y la conversión solo toma filas sin huella), por si se ejecuta
 * fuera de la transacción.
 */
class AddCiHmacColumns extends Migration
{
    /** [tabla, clave primaria, columna en claro, columna de la huella] */
    private const SOURCES = [
        ['estudiante', 'id_estudiante', 'ci', 'ci_hmac'],
        ['postulante', 'id_postulante', 'ci', 'ci_hmac'],
        ['auxiliar_temporal', 'id_usuario', 'ci', 'ci_hmac'],
        ['intento_ingreso', 'id_intento', 'ci_presentado', 'ci_hmac_presentado'],
    ];

    public function up(): void
    {
        app(CiKeyring::class)->assertUsable();

        $this->addColumns();
        $this->convert();
        $this->addIndexes();
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS public.unq_auxiliar_temporal_examen_ci_hmac_vigente');
        DB::statement('DROP INDEX IF EXISTS public.idx_estudiante_ci_hmac');
        DB::statement('ALTER TABLE public.postulante DROP CONSTRAINT IF EXISTS unq_postulante_ci_hmac');

        foreach (self::SOURCES as [$table, , , $fingerprintColumn]) {
            DB::statement("ALTER TABLE public.{$table} DROP CONSTRAINT IF EXISTS chk_{$table}_ci_hmac");
            DB::statement("ALTER TABLE public.{$table} DROP COLUMN IF EXISTS {$fingerprintColumn}");
        }

        DB::statement('ALTER TABLE public.intento_ingreso DROP COLUMN IF EXISTS ci_coincide');
    }

    private function addColumns(): void
    {
        DB::statement('ALTER TABLE public.estudiante ADD COLUMN IF NOT EXISTS ci_hmac char(64)');
        DB::statement('ALTER TABLE public.postulante ADD COLUMN IF NOT EXISTS ci_hmac char(64)');
        DB::statement('ALTER TABLE public.auxiliar_temporal ADD COLUMN IF NOT EXISTS ci_hmac char(64)');
        DB::statement('ALTER TABLE public.intento_ingreso ADD COLUMN IF NOT EXISTS ci_hmac_presentado char(64)');
        DB::statement('ALTER TABLE public.intento_ingreso ADD COLUMN IF NOT EXISTS ci_coincide boolean');

        foreach (self::SOURCES as [$table, , , $fingerprintColumn]) {
            $constraint = "chk_{$table}_ci_hmac";

            DB::statement(<<<SQL
                DO \$\$
                BEGIN
                    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = '{$constraint}') THEN
                        ALTER TABLE public.{$table}
                            ADD CONSTRAINT {$constraint} CHECK ({$fingerprintColumn} ~ '^[0-9a-f]{64}\$');
                    END IF;
                END \$\$
            SQL);
        }
    }

    private function convert(): void
    {
        $backfill = new CiFingerprintBackfill(app(CiFingerprint::class));

        foreach (self::SOURCES as [$table, $key, $plain, $fingerprint]) {
            if (! Schema::hasColumn($table, $plain)) {
                continue;
            }

            $invalid = $backfill->run($table, $key, $plain, $fingerprint);

            if ($invalid !== []) {
                throw new RuntimeException(sprintf(
                    'No se pudo convertir el CI de %d fila(s) de %s (%s: %s): el formato no es válido. '
                    . 'Corrija o borre esos CI y vuelva a correr la migración; no se aplicó ningún cambio.',
                    count($invalid),
                    $table,
                    $key,
                    implode(', ', array_slice($invalid, 0, 20))
                ));
            }
        }

        if (Schema::hasColumn('intento_ingreso', 'ci_presentado')) {
            DB::statement(<<<'SQL'
                UPDATE public.intento_ingreso AS i
                   SET ci_coincide = (i.ci_hmac_presentado = e.ci_hmac)
                  FROM public.estudiante AS e
                 WHERE e.id_estudiante = i.id_estudiante
                   AND e.ci_hmac IS NOT NULL
                   AND i.ci_hmac_presentado IS NOT NULL
                   AND i.ci_coincide IS NULL
            SQL);
        }
    }

    private function addIndexes(): void
    {
        // La huella del estudiante no es única (decisión 1.9 del líder): el índice solo acelera la comparación.
        DB::statement(
            'CREATE INDEX IF NOT EXISTS idx_estudiante_ci_hmac ON public.estudiante (ci_hmac) WHERE ci_hmac IS NOT NULL'
        );

        $this->guardingDuplicates('postulante', function (): void {
            DB::statement(<<<'SQL'
                DO $$
                BEGIN
                    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'unq_postulante_ci_hmac') THEN
                        ALTER TABLE public.postulante ADD CONSTRAINT unq_postulante_ci_hmac UNIQUE (ci_hmac);
                    END IF;
                END $$
            SQL);
        });

        $this->guardingDuplicates('auxiliar_temporal', function (): void {
            DB::statement(<<<'SQL'
                CREATE UNIQUE INDEX IF NOT EXISTS unq_auxiliar_temporal_examen_ci_hmac_vigente
                    ON public.auxiliar_temporal (id_examen, ci_hmac)
                    WHERE fecha_fin IS NULL
            SQL);
        });
    }

    /** Dos CI escritos distinto pueden tener la misma forma canónica: se avisa en vez de dejar el error crudo. */
    private function guardingDuplicates(string $table, callable $create): void
    {
        try {
            $create();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw new RuntimeException(
                "Hay CI repetidos en {$table} una vez normalizados. Revise esas filas y vuelva a correr la migración."
            );
        }
    }
}
