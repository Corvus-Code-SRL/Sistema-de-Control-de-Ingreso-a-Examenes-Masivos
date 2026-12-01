<?php

namespace Tests\Feature\RiskCenter\Academic\Rectification;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\RiskCenter\Academic\ApprovingTeacherStatusService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\SeedsRectifications;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * RNF-20 + HU-062: la regla de inactividad del docente aprobador (días configurados desde el cierre de su rol) no
 * depende del período vigente. Cambiarlo no altera la fecha desde la que se puede rectificar sin confirmación.
 */
class PeriodChangeRectificationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRectifications;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private array $context;

    private int $recordId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
        $this->context = $this->createReportingContext();
        $this->recordId = $this->insertApprovedRecord($this->context)['id_cr_estudiante'];
    }

    private function changeCurrentPeriod(): void
    {
        $year = AcademicYear::query()->firstOrCreate(['anio' => 2032], ['estado' => 'ACTIVO']);
        $type = PeriodType::query()->where('codigo', 1)->firstOrFail();
        $next = Period::query()->create([
            'id_gestion' => $year->id_gestion,
            'id_periodo' => $type->id_periodo,
            'vigente' => false,
            'estado' => 'ACTIVO',
        ]);

        Period::query()->update(['vigente' => false]);
        $next->forceFill(['vigente' => true])->save();
    }

    public function test_cambiar_el_periodo_no_altera_la_fecha_desde_la_que_se_puede_rectificar(): void
    {
        $teacherId = $this->makeApproverInactive($this->recordId, 100);
        $service = app(ApprovingTeacherStatusService::class);
        $before = $service->resolve($teacherId, $this->recordId);

        $this->changeCurrentPeriod();
        $after = $service->resolve($teacherId, $this->recordId);

        $this->assertFalse($after->active);
        $this->assertSame('ROL_CERRADO', $after->source);
        $this->assertTrue($before->eligibleFrom->equalTo($after->eligibleFrom));
    }

    public function test_pasados_los_dias_la_rectificacion_directa_sigue_funcionando_tras_cambiar_el_periodo(): void
    {
        $this->makeApproverInactive($this->recordId, 181);
        $this->changeCurrentPeriod();
        $this->mock(EntryControlSnapshotService::class, function ($mock) {
            $mock->shouldReceive('refreshBackground')->once()->with($this->context['id_estudiante']);
        });

        $this->postJson($this->rectifyUrl($this->recordId), [
            'motivo' => 'El docente ya no está; el reporte no tenía sustento.',
        ])->assertOk();

        $this->assertNotNull($this->recordRow($this->recordId)['rectificado_en']);
    }
}
