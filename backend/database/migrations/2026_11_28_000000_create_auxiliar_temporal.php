<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Auxiliares temporales de un examen (HU-067).
 *
 * El docente dueño de un examen crea una cuenta que solo sirve en ese examen y hasta el final de su día.
 * Esta migración solo agrega objetos y no modifica filas existentes: es idempotente y segura de repetir.
 *
 * - Rol «Auxiliar temporal» (se inserta solo si falta).
 * - examen_auxiliar.tipo: GRUPO (el auxiliar de grupo habilitado por HU-029/030, valor por defecto de las filas
 *   existentes) o TEMPORAL (la cuenta de esta historia).
 * - auxiliar_temporal: un perfil por cuenta, con el CI, el teléfono y el cierre. No guarda el vencimiento: se
 *   calcula con la fecha del examen y la hora de config('sciem.auxiliar_temporal.hora_fin').
 * - Las acciones de bitácora de la historia; accion.operacion no es UNIQUE, así que se insertan solo si faltan.
 *
 * down() aborta sin tocar nada si ya hay auxiliares temporales o filas de bitácora de sus acciones, porque
 * revertir perdería ese historial.
 */
class CreateAuxiliarTemporal extends Migration
{
    private const ROLE = [
        'Auxiliar temporal',
        'Ayuda en la puerta de un solo examen, hasta el final del día del examen.',
    ];

    private const ACTIONS = [
        ['CREAR_AUXILIAR_TEMPORAL', 'INSERT', 'Creación de un auxiliar temporal de examen'],
        ['REGENERAR_CLAVE_AUXILIAR_TEMPORAL', 'UPDATE', 'Regeneración de la contraseña de un auxiliar temporal'],
        ['DESACTIVAR_AUXILIAR_TEMPORAL', 'UPDATE', 'Desactivación de un auxiliar temporal antes de su vencimiento'],
        ['VENCER_AUXILIAR_TEMPORAL', 'UPDATE', 'Vencimiento de un auxiliar temporal al terminar el día del examen'],
    ];

    public function up()
    {
        DB::unprepared(sprintf(
            "INSERT INTO public.rol (nombre_rol, descripcion) SELECT '%1\$s', '%2\$s' "
            . "WHERE NOT EXISTS (SELECT 1 FROM public.rol WHERE nombre_rol = '%1\$s');",
            self::ROLE[0],
            self::ROLE[1]
        ));

        DB::unprepared(<<<'SQL'
ALTER TABLE public.examen_auxiliar
    ADD COLUMN IF NOT EXISTS tipo varchar(10) NOT NULL DEFAULT 'GRUPO';

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_examen_auxiliar_tipo'
                   AND conrelid = 'public.examen_auxiliar'::regclass) THEN
        ALTER TABLE public.examen_auxiliar
            ADD CONSTRAINT chk_examen_auxiliar_tipo CHECK (tipo IN ('GRUPO', 'TEMPORAL'));
    END IF;
END $$;

CREATE TABLE IF NOT EXISTS public.auxiliar_temporal (
    id_usuario  uuid NOT NULL,
    id_examen   integer NOT NULL,
    ci          varchar(15) NOT NULL,
    telefono    varchar(20),
    fecha_fin   timestamptz,
    motivo_fin  varchar(20),

    CONSTRAINT pk_auxiliar_temporal PRIMARY KEY (id_usuario)
);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_auxiliar_temporal_usuario'
                   AND conrelid = 'public.auxiliar_temporal'::regclass) THEN
        ALTER TABLE public.auxiliar_temporal
            ADD CONSTRAINT fk_auxiliar_temporal_usuario
            FOREIGN KEY (id_usuario) REFERENCES public.usuario(id_usuario);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_auxiliar_temporal_examen_auxiliar'
                   AND conrelid = 'public.auxiliar_temporal'::regclass) THEN
        ALTER TABLE public.auxiliar_temporal
            ADD CONSTRAINT fk_auxiliar_temporal_examen_auxiliar
            FOREIGN KEY (id_examen, id_usuario) REFERENCES public.examen_auxiliar(id_examen, id_usuario);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_auxiliar_temporal_motivo_fin'
                   AND conrelid = 'public.auxiliar_temporal'::regclass) THEN
        ALTER TABLE public.auxiliar_temporal
            ADD CONSTRAINT chk_auxiliar_temporal_motivo_fin CHECK (
                motivo_fin IN ('DESACTIVADO', 'VENCIDO', 'EXAMEN_CANCELADO')
            );
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_auxiliar_temporal_cierre'
                   AND conrelid = 'public.auxiliar_temporal'::regclass) THEN
        ALTER TABLE public.auxiliar_temporal
            ADD CONSTRAINT chk_auxiliar_temporal_cierre CHECK ((fecha_fin IS NULL) = (motivo_fin IS NULL));
    END IF;
END $$;

-- Un CI no se repite entre los auxiliares temporales vigentes de un mismo examen. Si la columna en claro ya se
-- reemplazó por su huella (RNF-08), el índice equivalente lo crea esa migración.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public'
               AND table_name = 'auxiliar_temporal' AND column_name = 'ci') THEN
        CREATE UNIQUE INDEX IF NOT EXISTS unq_auxiliar_temporal_examen_ci_vigente
            ON public.auxiliar_temporal (id_examen, ci)
            WHERE fecha_fin IS NULL;
    END IF;
END $$;

CREATE INDEX IF NOT EXISTS idx_auxiliar_temporal_examen
    ON public.auxiliar_temporal (id_examen);
SQL);

        foreach (self::ACTIONS as [$operation, $type, $description]) {
            DB::unprepared(sprintf(
                "INSERT INTO public.accion (operacion, tipo_operacion, descripcion) "
                . "SELECT '%1\$s', '%2\$s', '%3\$s' "
                . "WHERE NOT EXISTS (SELECT 1 FROM public.accion WHERE operacion = '%1\$s');",
                $operation,
                $type,
                $description
            ));
        }
    }

    public function down()
    {
        $profiles = DB::getSchemaBuilder()->hasTable('auxiliar_temporal')
            ? DB::table('auxiliar_temporal')->count()
            : 0;

        $logged = DB::table('log')
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->whereIn('accion.operacion', array_column(self::ACTIONS, 0))
            ->count();

        if ($profiles > 0 || $logged > 0) {
            throw new RuntimeException(sprintf(
                'No se revirtieron los auxiliares temporales: hay %d cuenta(s) y %d fila(s) de bitácora de sus '
                . 'acciones. Revertir perdería ese historial. No se modificó nada.',
                $profiles,
                $logged
            ));
        }

        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS public.auxiliar_temporal;
ALTER TABLE public.examen_auxiliar DROP CONSTRAINT IF EXISTS chk_examen_auxiliar_tipo;
ALTER TABLE public.examen_auxiliar DROP COLUMN IF EXISTS tipo;
SQL);

        DB::table('accion')->whereIn('operacion', array_column(self::ACTIONS, 0))->delete();

        DB::table('rol')
            ->where('nombre_rol', self::ROLE[0])
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('usuario_rol')->whereColumn('usuario_rol.id_rol', 'rol.id_rol');
            })
            ->delete();
    }
}
