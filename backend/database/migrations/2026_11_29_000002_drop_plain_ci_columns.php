<?php

use App\Support\Database\CiFingerprintBackfill;
use App\Support\Identity\CiFingerprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CI solo como huella (RNF de CI cifrado), paso 2: quita el CI en claro.
 *
 * Se detiene si alguna fila todavía tiene CI sin huella: la migración anterior debe haber terminado bien.
 * Quitar la columna es irreversible: down() solo la vuelve a crear vacía, el texto no se puede recuperar.
 */
class DropPlainCiColumns extends Migration
{
    /** [tabla, columna en claro, columna de la huella] */
    private const SOURCES = [
        ['estudiante', 'ci', 'ci_hmac'],
        ['postulante', 'ci', 'ci_hmac'],
        ['auxiliar_temporal', 'ci', 'ci_hmac'],
        ['intento_ingreso', 'ci_presentado', 'ci_hmac_presentado'],
    ];

    public function up(): void
    {
        $this->assertNothingPending();

        DB::statement('ALTER TABLE public.postulante ALTER COLUMN ci_hmac SET NOT NULL');
        DB::statement('ALTER TABLE public.auxiliar_temporal ALTER COLUMN ci_hmac SET NOT NULL');

        DB::statement('DROP INDEX IF EXISTS public.unq_auxiliar_temporal_examen_ci_vigente');

        foreach (self::SOURCES as [$table, $plain]) {
            DB::statement("ALTER TABLE public.{$table} DROP COLUMN IF EXISTS {$plain}");
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE public.estudiante ADD COLUMN IF NOT EXISTS ci varchar(10)');
        DB::statement('ALTER TABLE public.postulante ADD COLUMN IF NOT EXISTS ci varchar(10)');
        DB::statement('ALTER TABLE public.auxiliar_temporal ADD COLUMN IF NOT EXISTS ci varchar(15)');
        DB::statement('ALTER TABLE public.intento_ingreso ADD COLUMN IF NOT EXISTS ci_presentado varchar(10)');

        DB::statement('ALTER TABLE public.postulante ALTER COLUMN ci_hmac DROP NOT NULL');
        DB::statement('ALTER TABLE public.auxiliar_temporal ALTER COLUMN ci_hmac DROP NOT NULL');
    }

    private function assertNothingPending(): void
    {
        $backfill = new CiFingerprintBackfill(app(CiFingerprint::class));

        foreach (self::SOURCES as [$table, $plain, $fingerprint]) {
            if (! Schema::hasColumn($table, $plain)) {
                continue;
            }

            $pending = $backfill->pending($table, $plain, $fingerprint)->count();

            if ($pending > 0) {
                throw new RuntimeException(
                    "{$table} todavía tiene {$pending} fila(s) con CI sin huella. "
                    . 'Corra primero la migración que agrega ci_hmac y revise sus errores; no se borró nada.'
                );
            }
        }
    }
}
