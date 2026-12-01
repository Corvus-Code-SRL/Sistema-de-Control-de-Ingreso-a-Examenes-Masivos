<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Datos de catálogo que carga la migración del esquema único (sciem_datos_catalogo.sql): cinco períodos, el rol de
 * auxiliar temporal y diez acciones de bitácora. El script se puede repetir sin duplicar filas.
 */
class CatalogDataTest extends TestCase
{
    use DatabaseTransactions;

    private const ACTIONS = [
        'RECTIFICAR_REGISTRO' => 'UPDATE',
        'INVITAR_COLABORADOR' => 'INSERT',
        'SOLICITAR_RECTIFICACION' => 'INSERT',
        'ACEPTAR_RECTIFICACION' => 'UPDATE',
        'RECHAZAR_RECTIFICACION' => 'UPDATE',
        'RECTIFICAR_SIN_CONFIRMACION' => 'UPDATE',
        'CREAR_AUXILIAR_TEMPORAL' => 'INSERT',
        'REGENERAR_CLAVE_AUXILIAR_TEMPORAL' => 'UPDATE',
        'DESACTIVAR_AUXILIAR_TEMPORAL' => 'UPDATE',
        'VENCER_AUXILIAR_TEMPORAL' => 'UPDATE',
    ];

    public function test_el_catalogo_de_periodos_tiene_sus_cinco_codigos_y_nombres(): void
    {
        $this->assertSame(
            [0 => 'Anual', 1 => 'Semestre 1', 2 => 'Semestre 2', 3 => 'Verano', 4 => 'Invierno'],
            DB::table('periodo')->orderBy('codigo')->pluck('nombre', 'codigo')->all()
        );
    }

    public function test_el_rol_de_auxiliar_temporal_existe_una_sola_vez(): void
    {
        $this->assertSame(1, DB::table('rol')->where('nombre_rol', 'Auxiliar temporal')->count());
    }

    public function test_las_diez_acciones_de_bitacora_existen_con_su_tipo_de_operacion(): void
    {
        $found = DB::table('accion')
            ->whereIn('operacion', array_keys(self::ACTIONS))
            ->pluck('tipo_operacion', 'operacion')
            ->all();

        ksort($found);
        $expected = self::ACTIONS;
        ksort($expected);

        $this->assertSame($expected, $found);
        $this->assertSame(
            count(self::ACTIONS),
            DB::table('accion')->whereIn('operacion', array_keys(self::ACTIONS))->count()
        );
    }

    public function test_repetir_el_script_de_catalogo_no_duplica_ni_cambia_filas(): void
    {
        $snapshot = fn (): array => [
            DB::table('periodo')->orderBy('id_periodo')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('rol')->where('nombre_rol', 'Auxiliar temporal')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('accion')->whereIn('operacion', array_keys(self::ACTIONS))->orderBy('id_accion')
                ->get()->map(fn ($row) => (array) $row)->all(),
        ];
        $before = $snapshot();

        DB::unprepared(file_get_contents(database_path('schema/sciem_datos_catalogo.sql')));

        $this->assertSame($before, $snapshot());
    }
}
