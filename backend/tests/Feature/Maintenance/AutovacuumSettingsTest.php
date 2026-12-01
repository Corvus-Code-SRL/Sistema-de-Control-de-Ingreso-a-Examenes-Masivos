<?php

namespace Tests\Feature\Maintenance;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** RNF-14: las tablas de alta escritura tienen un autovacuum más frecuente. */
class AutovacuumSettingsTest extends TestCase
{
    private const TABLES = ['examen_estudiante', 'intento_ingreso', 'log'];

    private const SETTINGS = [
        'autovacuum_vacuum_scale_factor=0.05',
        'autovacuum_analyze_scale_factor=0.02',
    ];

    public function test_las_tablas_de_alta_escritura_tienen_el_autovacuum_ajustado(): void
    {
        foreach (self::TABLES as $table) {
            $options = DB::selectOne(
                "select coalesce(array_to_string(reloptions, ','), '') as opciones
                   from pg_class where oid = ?::regclass",
                ["public.{$table}"]
            )->opciones;

            foreach (self::SETTINGS as $setting) {
                $this->assertStringContainsString($setting, $options, "{$table}: falta {$setting}");
            }
        }
    }
}
