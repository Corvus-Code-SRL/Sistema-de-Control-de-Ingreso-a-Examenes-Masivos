<?php

namespace Tests\Feature\Seeders;

use App\Support\FaultTypeCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Una base recién migrada (el esquema que TestCase arma con DROP SCHEMA + migrate) queda con los
 * catálogos del sistema al correr `db:seed`, sin pasos manuales: 13 tipos de falta y todas las acciones.
 */
class DatabaseSeederTest extends TestCase
{
    use DatabaseTransactions;

    private function counts(): array
    {
        return [
            'tipo_falta' => DB::table('tipo_falta')->count(),
            'accion' => DB::table('accion')->count(),
            'rol' => DB::table('rol')->count(),
            'tipo_examen' => DB::table('tipo_examen')->count(),
        ];
    }

    public function test_el_seeder_general_carga_el_catalogo_de_faltas_y_todas_las_acciones(): void
    {
        $this->assertSame(0, DB::table('tipo_falta')->count());
        $this->assertSame(ActionSeederTest::ACTION_COUNT, DB::table('accion')->count());

        $this->seed(DatabaseSeeder::class);

        $counts = $this->counts();
        $this->assertSame(count(FaultTypeCatalog::TYPES), $counts['tipo_falta']);
        $this->assertSame(ActionSeederTest::ACTION_COUNT, $counts['accion']);
        $this->assertEqualsCanonicalizing(
            array_column(FaultTypeCatalog::TYPES, 'nombre'),
            DB::table('tipo_falta')->where('activo', true)->pluck('nombre')->all()
        );
    }

    public function test_repetir_el_seeder_general_no_duplica_nada(): void
    {
        $this->seed(DatabaseSeeder::class);
        $first = $this->counts();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($first, $this->counts());
    }
}
