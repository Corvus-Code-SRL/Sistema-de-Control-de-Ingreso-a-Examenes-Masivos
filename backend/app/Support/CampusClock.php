<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * El «ahora» del campus. La aplicación corre en UTC: las fechas de calendario (hoy, año actual) se toman en la
 * zona horaria del sistema para que desde las 20:00 de La Paz no cuenten como el día siguiente.
 */
final class CampusClock
{
    public static function now(): Carbon
    {
        return Carbon::now(config('sciem.zona_horaria'));
    }

    /** Fecha de hoy (Y-m-d) en el campus. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }
}
