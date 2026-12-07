<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Habilitar y deshabilitar cuentas: fecha en que se deshabilitó la cuenta y sus dos acciones de bitácora.
 *
 * Solo agrega: la columna es opcional (las cuentas ya deshabilitadas quedan sin fecha) y las acciones se
 * insertan solo si faltan. Las mismas filas están en ActionSeeder, que el deploy corre en cada `up`.
 */
class AddAccountDisableDate extends Migration
{
    private const ACTIONS = [
        ['DESHABILITAR_CUENTA', 'Deshabilitación de una cuenta de usuario'],
        ['HABILITAR_CUENTA', 'Habilitación de una cuenta de usuario deshabilitada'],
    ];

    public function up(): void
    {
        DB::statement(
            'ALTER TABLE public.usuario ADD COLUMN IF NOT EXISTS fecha_deshabilitacion timestamp with time zone'
        );

        foreach (self::ACTIONS as [$operation, $description]) {
            DB::statement(
                "INSERT INTO public.accion (operacion, tipo_operacion, descripcion)
                SELECT ?, 'UPDATE', ?
                WHERE NOT EXISTS (SELECT 1 FROM public.accion WHERE operacion = ?)",
                [$operation, $description, $operation]
            );
        }
    }

    /** No borra datos: la columna y las acciones usadas en la bitácora se conservan. */
    public function down(): void
    {
    }
}
