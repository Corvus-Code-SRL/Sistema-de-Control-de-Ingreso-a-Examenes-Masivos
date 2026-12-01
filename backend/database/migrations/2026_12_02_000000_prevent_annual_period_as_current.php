<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El período 0 (Anual) puede solaparse con los demás: no puede ser el período vigente.
 *
 * Un CHECK no puede consultar `periodo`, por eso lo hace un trigger. Solo valida las escrituras nuevas: las filas
 * que ya existan no se tocan ni se borran, y la fila 0 del catálogo se conserva.
 */
class PreventAnnualPeriodAsCurrent extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE FUNCTION public.fn_gestion_periodo_vigente_no_anual() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.periodo WHERE id_periodo = NEW.id_periodo AND codigo = 0) THEN
        RAISE EXCEPTION 'El período Anual (0) no puede ser el período vigente.'
            USING ERRCODE = 'check_violation';
    END IF;

    RETURN NEW;
END;
$$;

CREATE TRIGGER trg_gestion_periodo_vigente_no_anual
    BEFORE INSERT OR UPDATE OF vigente, id_periodo ON public.gestion_periodo
    FOR EACH ROW
    WHEN (NEW.vigente)
    EXECUTE FUNCTION public.fn_gestion_periodo_vigente_no_anual();
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS trg_gestion_periodo_vigente_no_anual ON public.gestion_periodo;
DROP FUNCTION IF EXISTS public.fn_gestion_periodo_vigente_no_anual();
SQL);
    }
}
