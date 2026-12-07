<?php

namespace Tests\Feature\RiskCenter\Academic\Rectification;

use App\Models\User;
use App\Services\RiskCenter\Academic\ApprovingTeacherStatusService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsRectifications;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * HU-062: la fecha de inactividad del docente aprobador sale de la deshabilitación de su cuenta (CUENTA_DESHABILITADA);
 * ROL_CERRADO y PRIMERA_DETECCION siguen de respaldo.
 */
class ApproverDisabledAccountTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRectifications;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private int $recordId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
        $this->recordId = $this->insertApprovedRecord($this->createReportingContext())['id_cr_estudiante'];
    }

    private function disable(string $teacherId, int $daysAgo): void
    {
        DB::table('usuario')->where('id_usuario', $teacherId)->update([
            'estado' => User::ESTADO_INACTIVO,
            'fecha_deshabilitacion' => now()->subDays($daysAgo)->startOfSecond(),
        ]);
    }

    public function test_la_cuenta_deshabilitada_con_su_rol_abierto_usa_la_fecha_de_deshabilitacion(): void
    {
        $teacherId = $this->makeApproverActive($this->recordId);
        $this->disable($teacherId, 40);

        $status = app(ApprovingTeacherStatusService::class)->resolve($teacherId, $this->recordId);

        $this->assertFalse($status->active);
        $this->assertSame('CUENTA_DESHABILITADA', $status->source);
        $this->assertTrue($status->inactiveSince->isSameDay(now()->subDays(40)));
        $this->assertTrue($status->eligibleFrom->isSameDay(now()->subDays(40)->addDays(180)));
        $this->assertSame(0, DB::table('docente_inactivo_deteccion')->count());
    }

    public function test_pasado_el_plazo_desde_la_deshabilitacion_se_puede_rectificar_sin_confirmacion(): void
    {
        $teacherId = $this->makeApproverActive($this->recordId);
        $this->disable($teacherId, 181);

        $status = app(ApprovingTeacherStatusService::class)->resolve($teacherId, $this->recordId);

        $this->assertTrue($status->canVoidWithoutConfirmation());
    }

    public function test_al_habilitar_de_nuevo_el_docente_vuelve_a_estar_activo(): void
    {
        $teacherId = $this->makeApproverActive($this->recordId);
        $this->disable($teacherId, 10);
        DB::table('usuario')->where('id_usuario', $teacherId)->update([
            'estado' => User::ESTADO_ACTIVO,
            'fecha_deshabilitacion' => null,
        ]);

        $status = app(ApprovingTeacherStatusService::class)->resolve($teacherId, $this->recordId);

        $this->assertTrue($status->active);
        $this->assertNull($status->source);
    }

    public function test_una_cuenta_deshabilitada_sin_fecha_conserva_el_respaldo_primera_deteccion(): void
    {
        $teacherId = $this->makeApproverActive($this->recordId);
        DB::table('usuario')->where('id_usuario', $teacherId)->update(['estado' => User::ESTADO_INACTIVO]);

        $status = app(ApprovingTeacherStatusService::class)->resolve($teacherId, $this->recordId, true);

        $this->assertSame('PRIMERA_DETECCION', $status->source);
    }

    public function test_un_rol_cerrado_con_la_cuenta_activa_conserva_rol_cerrado(): void
    {
        $teacherId = $this->makeApproverInactive($this->recordId, 30);

        $status = app(ApprovingTeacherStatusService::class)->resolve($teacherId, $this->recordId);

        $this->assertSame('ROL_CERRADO', $status->source);
    }
}
