<?php

namespace Tests\Feature\Database;

use AddContextToTipoFalta;
use App\Support\FaultTypeCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\TestCase;

/**
 * La migración de contextos sobre una base como la de producción: con tipos antiguos y reportes que los usan. Cada
 * prueba corre en una transacción, así que el cambio de esquema se deshace al terminar.
 */
class FaultTypeContextMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRiskCenterRecords;

    private function migration(): AddContextToTipoFalta
    {
        require_once database_path('migrations/2026_12_09_000001_add_context_to_tipo_falta.php');

        return new AddContextToTipoFalta();
    }

    public function test_con_tipos_previos_aplica_el_catalogo_y_los_reportes_conservan_su_tipo(): void
    {
        $migration = $this->migration();
        $migration->down();
        $context = $this->createReportingContext();
        DB::table('tipo_falta')->where('id_falta', $context['id_tipo_falta'])
            ->update(['nombre' => 'Conducta indebida']);
        $reportId = $this->insertStudentReport($context);

        $migration->up();

        $old = DB::table('tipo_falta')->where('id_falta', $context['id_tipo_falta'])->first();
        $this->assertSame('Conducta indebida', $old->nombre);
        $this->assertFalse($old->activo);
        $this->assertSame(
            $context['id_tipo_falta'],
            DB::table('reporte_estudiante')->where('id_reporte_est', $reportId)->value('id_tipo_falta')
        );
        $this->assertSame(
            count(FaultTypeCatalog::TYPES),
            DB::table('tipo_falta')->where('activo', true)->count()
        );
    }

    public function test_con_la_tabla_vacia_solo_crea_las_columnas(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('tipo_falta', 'contexto'));

        $migration->up();

        $this->assertTrue(Schema::hasColumn('tipo_falta', 'contexto'));
        $this->assertTrue(Schema::hasColumn('tipo_falta', 'activo'));
        $this->assertTrue(Schema::hasColumn('tipo_falta', 'es_otra'));
        $this->assertSame(0, DB::table('tipo_falta')->count());
    }

    public function test_la_base_rechaza_un_contexto_desconocido(): void
    {
        $this->expectException(QueryException::class);

        DB::table('tipo_falta')->insert(['nombre' => 'Cualquiera', 'contexto' => 'OTRO']);
    }
}
