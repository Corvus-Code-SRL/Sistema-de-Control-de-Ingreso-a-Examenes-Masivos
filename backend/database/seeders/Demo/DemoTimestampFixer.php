<?php

namespace Database\Seeders\Demo;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Única clase del poblado demo que corrige fechas con UPDATE directos.
 *
 * Estas 12 columnas toman la hora de PostgreSQL (DEFAULT CURRENT_TIMESTAMP), no la de PHP, así que ignoran el
 * reloj simulado (Carbon::setTestNow) con que el poblado recorre el pasado. Antes de cada paso se toma una marca
 * con la hora real de la base (clock_timestamp()); después, cada columna que quedó con una hora igual o
 * posterior a esa marca recibe la hora simulada del paso. Solo toca filas creadas por ese paso: los datos base
 * son anteriores al comando y las filas ya corregidas quedan en el pasado.
 */
final class DemoTimestampFixer
{
    /** @var array<int, array{0: string, 1: string}> tabla y columna */
    public const COLUMNS = [
        ['log', 'fecha_hora'],
        ['central_riesgo', 'fecha_registro'],
        ['reporte_estudiante', 'fecha_reporte'],
        ['solicitud_rectificacion', 'fecha_solicitud'],
        ['invitacion_examen', 'fecha_invitacion'],
        ['enlace_registro_identidad', 'fecha_solicitud'],
        ['examen_auxiliar', 'fecha_habilitacion'],
        ['usuario_rol', 'fecha_inicio'],
        ['docente_inactivo_deteccion', 'detectado_en'],
        ['identidad_estudiante', 'fecha_envio'],
        ['oferta_academica', 'fecha_registro'],
        ['grupo_oferta', 'fecha_registro'],
    ];

    public function mark(): string
    {
        return (string) DB::selectOne('select clock_timestamp()::text as now')->now;
    }

    public function fix(string $mark, Carbon $simulated): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            DB::update(
                "update {$table} set {$column} = ? where {$column} >= ?::timestamptz",
                [$simulated->toIso8601String(), $mark]
            );
        }
    }
}
