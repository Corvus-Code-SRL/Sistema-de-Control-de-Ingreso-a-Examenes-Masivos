<?php

use App\Support\FaultTypeCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrupa los tipos de falta por contexto: `contexto` (control de ingreso, examen en curso o ambos), `activo` (un tipo
 * retirado no se ofrece, pero los reportes antiguos lo conservan) y `es_otra` (la opción que se lista al final).
 *
 * En una base que ya tiene tipos aplica de inmediato el catálogo oficial. En una instalación nueva la tabla está
 * vacía y la llena IncidentTypeSeeder; el despliegue corre `migrate` y luego `db:seed`.
 */
class AddContextToTipoFalta extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE public.tipo_falta
    ADD COLUMN IF NOT EXISTS contexto character varying(20) NOT NULL DEFAULT 'AMBOS',
    ADD COLUMN IF NOT EXISTS activo boolean NOT NULL DEFAULT true,
    ADD COLUMN IF NOT EXISTS es_otra boolean NOT NULL DEFAULT false;

ALTER TABLE public.tipo_falta DROP CONSTRAINT IF EXISTS chk_tipo_falta_contexto;

ALTER TABLE public.tipo_falta
    ADD CONSTRAINT chk_tipo_falta_contexto CHECK (contexto IN ('INGRESO', 'EN_CURSO', 'AMBOS'));
SQL);

        if (DB::table('tipo_falta')->exists()) {
            FaultTypeCatalog::sync();
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE public.tipo_falta
    DROP CONSTRAINT IF EXISTS chk_tipo_falta_contexto,
    DROP COLUMN IF EXISTS contexto,
    DROP COLUMN IF EXISTS activo,
    DROP COLUMN IF EXISTS es_otra;
SQL);
    }
}
