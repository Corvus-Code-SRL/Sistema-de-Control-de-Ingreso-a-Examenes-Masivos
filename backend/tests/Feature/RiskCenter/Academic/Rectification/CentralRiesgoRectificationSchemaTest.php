<?php

namespace Tests\Feature\RiskCenter\Academic\Rectification;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeedsRectifications;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * HU-062: columnas de rectificación de central_riesgo (las tres juntas o ninguna), sus índices de registros
 * activos y la acción de bitácora RECTIFICAR_REGISTRO.
 */
class CentralRiesgoRectificationSchemaTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRectifications;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private const FOREIGN_KEY_VIOLATION = '23503';

    private const CHECK_VIOLATION = '23514';

    private array $context;

    private int $recordId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
        $this->context = $this->createReportingContext();
        $this->recordId = $this->insertApprovedRecord($this->context)['id_cr_estudiante'];
    }

    /** @param array<string, mixed> $values */
    private function assertUpdateRejected(array $values, string $sqlState): void
    {
        try {
            DB::transaction(
                fn () => DB::table('central_riesgo')->where('id_cr_estudiante', $this->recordId)->update($values)
            );
            $this->fail('La base debía rechazar la actualización.');
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, (string) $exception->getCode());
        }
    }

    public function test_agrega_las_tres_columnas_nulas_y_no_crea_otra_tabla(): void
    {
        $this->assertTrue(Schema::hasColumns('central_riesgo', [
            'rectificado_en', 'id_usuario_rectificador', 'motivo_rectificacion',
        ]));
        $this->assertFalse(Schema::hasTable('central_riesgo_version'));

        $row = $this->recordRow($this->recordId);
        $this->assertNull($row['rectificado_en']);
        $this->assertNull($row['id_usuario_rectificador']);
        $this->assertNull($row['motivo_rectificacion']);
    }

    public function test_no_toca_el_reporte_original(): void
    {
        $this->assertFalse(Schema::hasColumn('reporte_estudiante', 'rectificado_en'));
        $this->assertFalse(Schema::hasColumn('reporte_estudiante', 'motivo_rectificacion'));
    }

    public function test_crea_los_indices_parciales_de_registros_activos(): void
    {
        $indexes = DB::table('pg_indexes')->where('tablename', 'central_riesgo')->pluck('indexdef', 'indexname');

        $active = 'WHERE (rectificado_en IS NULL)';

        $this->assertStringContainsString($active, $indexes['idx_central_riesgo_activo_estudiante']);
        $this->assertStringContainsString('(id_estudiante)', $indexes['idx_central_riesgo_activo_estudiante']);
        $this->assertStringContainsString($active, $indexes['idx_central_riesgo_activo_fecha']);
        $this->assertArrayHasKey('idx_central_riesgo_estudiante', $indexes->all());
    }

    public function test_acepta_las_tres_columnas_juntas(): void
    {
        $this->voidRecord($this->recordId);

        $row = $this->recordRow($this->recordId);
        $this->assertNotNull($row['rectificado_en']);
        $this->assertSame($this->administratorId, $row['id_usuario_rectificador']);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public function incompleteRectifications(): array
    {
        $at = '2026-10-20 15:00:00+00';

        return [
            'solo la fecha' => [['rectificado_en' => $at]],
            'solo el motivo' => [['motivo_rectificacion' => 'Motivo suficiente.']],
            'fecha y motivo sin administrador' => [
                ['rectificado_en' => $at, 'motivo_rectificacion' => 'Motivo suficiente.'],
            ],
            'motivo vacío' => [['rectificado_en' => $at, 'motivo_rectificacion' => '   ', 'con_admin' => true]],
        ];
    }

    /** @dataProvider incompleteRectifications */
    public function test_el_check_exige_las_tres_columnas_juntas(array $values): void
    {
        if (($values['con_admin'] ?? false) === true) {
            unset($values['con_admin']);
            $values['id_usuario_rectificador'] = $this->administratorId;
        }

        $this->assertUpdateRejected($values, self::CHECK_VIOLATION);
    }

    public function test_el_administrador_debe_ser_un_usuario_existente(): void
    {
        $this->assertUpdateRejected([
            'rectificado_en' => '2026-10-20 15:00:00+00',
            'id_usuario_rectificador' => '00000000-0000-0000-0000-000000000000',
            'motivo_rectificacion' => 'Motivo suficiente.',
        ], self::FOREIGN_KEY_VIOLATION);
    }

    public function test_la_accion_de_bitacora_existe_una_sola_vez(): void
    {
        $this->assertSame(1, DB::table('accion')->where('operacion', 'RECTIFICAR_REGISTRO')->count());
        $this->assertSame(
            'UPDATE',
            DB::table('accion')->where('operacion', 'RECTIFICAR_REGISTRO')->value('tipo_operacion')
        );
    }
}
