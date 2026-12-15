<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\TestCase;

/** Migración de `evidencia_reporte`: copia la evidencia existente, se puede repetir y se puede revertir. */
class ReportEvidenceMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRiskCenterRecords;

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        require_once database_path('migrations/2026_12_10_000000_create_evidencia_reporte.php');
        $this->migration = new \CreateEvidenciaReporte();
    }

    private function tableExists(): bool
    {
        return DB::selectOne("select to_regclass('public.evidencia_reporte') is not null as existe")->existe;
    }

    private function reportWithEvidence(array $context, ?string $path): int
    {
        return $this->insertStudentReport($context, ['evidencia_url' => $path, 'evidencia_public_id' => $path]);
    }

    public function test_copia_la_evidencia_existente_como_primera_foto_sin_duplicar(): void
    {
        $this->migration->down();
        $context = $this->createReportingContext();
        $with = $this->reportWithEvidence($context, 'evidencias/reportes/antigua.png');
        $without = $this->reportWithEvidence($context, null);

        $this->migration->up();
        $this->migration->up();

        $rows = DB::table('evidencia_reporte')->whereIn('id_reporte_est', [$with, $without])->get();
        $this->assertCount(1, $rows);
        $this->assertSame($with, $rows[0]->id_reporte_est);
        $this->assertSame('evidencias/reportes/antigua.png', $rows[0]->ruta);
        $this->assertSame(1, $rows[0]->orden);
        $this->assertSame(
            'evidencias/reportes/antigua.png',
            DB::table('reporte_estudiante')->where('id_reporte_est', $with)->value('evidencia_public_id')
        );
    }

    public function test_down_quita_la_tabla_y_up_la_vuelve_a_crear(): void
    {
        $this->migration->down();
        $this->migration->down();
        $this->assertFalse($this->tableExists());

        $this->migration->up();
        $this->assertTrue($this->tableExists());
    }

    /** @return array<string, array{0: int}> */
    public function invalidOrders(): array
    {
        return ['cero' => [0], 'cuarta' => [4], 'repetida' => [1]];
    }

    /** @dataProvider invalidOrders */
    public function test_la_base_no_admite_un_orden_fuera_de_1_a_3_ni_repetido(int $order): void
    {
        $id = $this->reportWithEvidence($this->createReportingContext(), null);
        DB::table('evidencia_reporte')->insert(['id_reporte_est' => $id, 'ruta' => 'evidencias/a.png', 'orden' => 1]);

        $this->expectException(QueryException::class);
        DB::table('evidencia_reporte')->insert([
            'id_reporte_est' => $id, 'ruta' => 'evidencias/b.png', 'orden' => $order,
        ]);
    }
}
