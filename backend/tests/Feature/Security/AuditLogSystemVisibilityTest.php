<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\SystemActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\SeedsAuditLogRows;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * La bitácora oculta lo que la cuenta de sistema firma al preparar el sistema y conserva sus automatizaciones.
 */
class AuditLogSystemVisibilityTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAuditLogRows;
    use SeedsSecurityAccounts;

    private User $system;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareAuditLog();

        $this->system = User::findOrFail((string) app(SystemActor::class)->id());
    }

    public function test_se_ocultan_las_operaciones_de_preparacion_firmadas_por_el_sistema(): void
    {
        $this->logRow($this->system, 'CREAR', 'permiso', null, ['nombre_permiso' => 'ingreso.operar']);
        $this->logRow($this->system, 'CREAR', 'usuario', null, ['id_usuario' => $this->admin->id_usuario]);
        $this->logRow($this->system, 'ASIGNAR_ROL', 'usuario_rol', null, ['id_usuario' => $this->admin->id_usuario]);
        $this->logRow($this->system, 'MODIFICAR', 'permiso_rol', ['estado' => 'A'], ['estado' => 'B']);

        $this->getJson('/api/bitacora')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/bitacora?accion=CREAR')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_se_conservan_las_automatizaciones_del_sistema(): void
    {
        $this->logRow($this->system, 'VENCER_AUXILIAR_TEMPORAL', 'auxiliar_temporal', null, ['id_examen' => 1]);
        $this->logRow($this->system, 'MODIFICAR', 'gestion_periodo', ['vigente' => true], ['vigente' => false]);

        $response = $this->getJson('/api/bitacora')->assertOk()->assertJsonCount(2, 'data');

        $this->assertSame(['sistema', 'sistema'], $response->json('data.*.usuario.tipo'));
    }

    public function test_una_modificacion_de_sistema_de_otra_tabla_sigue_oculta(): void
    {
        $this->logRow($this->system, 'MODIFICAR', 'ui_permiso', ['estado' => 'A'], ['estado' => 'B']);

        $this->getJson('/api/bitacora')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_detalle_de_una_fila_oculta_responde_404(): void
    {
        $hidden = $this->logRow($this->system, 'CREAR', 'permiso', null, ['nombre_permiso' => 'x']);
        $visible = $this->logRow($this->system, 'VENCER_AUXILIAR_TEMPORAL', 'auxiliar_temporal', null, ['a' => 1]);

        $this->getJson("/api/bitacora/{$hidden}")->assertNotFound();
        $this->getJson("/api/bitacora/{$visible}")->assertOk();
    }

    public function test_las_operaciones_de_personas_no_cambian(): void
    {
        $teacher = $this->namedAccount('Marcelo', 'Quiroga', '10452', Role::DOCENTE);
        $this->logRow($teacher, 'CREAR', 'examen', null, ['id_examen' => 1]);
        $this->logRow($this->admin, 'CREAR', 'ambiente', null, ['id_ambiente' => 1]);

        $this->getJson('/api/bitacora')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_sin_lista_blanca_no_se_muestra_nada_de_sistema(): void
    {
        config(['sciem.bitacora.acciones_sistema_visibles' => []]);
        $this->logRow($this->system, 'VENCER_AUXILIAR_TEMPORAL', 'auxiliar_temporal', null, ['id_examen' => 1]);

        $this->getJson('/api/bitacora')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_los_totales_del_reporte_tambien_los_excluyen(): void
    {
        $this->logRow($this->system, 'CREAR', 'permiso', null, ['nombre_permiso' => 'x']);
        $this->logRow($this->admin, 'CREAR', 'ambiente', null, ['id_ambiente' => 1]);

        $totals = app(\App\Services\Security\AuditLogQueryService::class)->reportTotals([]);

        $this->assertSame(1, $totals['total_operaciones']);
    }
}
