<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\SystemActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsAuditLogRows;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/** Habilitar y deshabilitar cuentas: reglas, corte de sesión y bitácora. */
class AccountStatusTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAuditLogRows;
    use SeedsSecurityAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAuditLog();
    }

    private function disableUrl(User $user): string
    {
        return '/api/usuarios/' . $user->id_usuario . '/deshabilitar';
    }

    private function enableUrl(User $user): string
    {
        return '/api/usuarios/' . $user->id_usuario . '/habilitar';
    }

    private function login(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['cod_sis' => $user->cod_sis, 'password' => 'password']);
    }

    public function test_deshabilita_una_cuenta_y_guarda_la_fecha(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $this->postJson($this->disableUrl($teacher))
            ->assertOk()
            ->assertJsonPath('data.estado', User::ESTADO_INACTIVO);

        $teacher->refresh();
        $this->assertSame(User::ESTADO_INACTIVO, $teacher->estado);
        $this->assertNotNull($teacher->fecha_deshabilitacion);
    }

    public function test_la_cuenta_deshabilitada_no_inicia_sesion_y_al_habilitarla_vuelve_a_entrar(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $this->postJson($this->disableUrl($teacher))->assertOk();
        $this->login($teacher)->assertStatus(403);

        $this->actAs($this->admin);
        $this->postJson($this->enableUrl($teacher))
            ->assertOk()
            ->assertJsonPath('data.estado', User::ESTADO_ACTIVO);

        $teacher->refresh();
        $this->assertNull($teacher->fecha_deshabilitacion);
        $this->login($teacher)->assertOk();
    }

    public function test_la_sesion_abierta_deja_de_funcionar_al_deshabilitar_la_cuenta(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);
        $token = $this->login($teacher)->sessionToken();
        $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/user')->assertOk();

        $this->actAs($this->admin);
        $this->postJson($this->disableUrl($teacher))->assertOk();

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $teacher->id_usuario)->count());
        $this->assertNotNull(
            DB::table('sesion')->where('id_usuario', $teacher->id_usuario)->value('hora_salida')
        );
    }

    public function test_un_administrador_no_puede_deshabilitar_su_propia_cuenta(): void
    {
        $other = $this->createAccount(Role::ADMINISTRADOR);

        $this->postJson($this->disableUrl($this->admin))
            ->assertForbidden()
            ->assertJsonPath('message', 'No puede deshabilitar su propia cuenta. Pídalo a otro administrador.');

        $this->assertSame(User::ESTADO_ACTIVO, $this->admin->refresh()->estado);
        $this->assertSame(User::ESTADO_ACTIVO, $other->refresh()->estado);
    }

    public function test_la_cuenta_de_sistema_no_se_habilita_ni_se_deshabilita(): void
    {
        $system = User::findOrFail((string) app(SystemActor::class)->id());

        $this->postJson($this->disableUrl($system))
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta de sistema no puede habilitarse ni deshabilitarse.');
        $this->postJson($this->enableUrl($system))->assertForbidden();

        $this->assertSame(User::ESTADO_ACTIVO, $system->refresh()->estado);
    }

    public function test_las_cuentas_de_auxiliar_temporal_se_excluyen(): void
    {
        $temporary = User::factory()->create(['cod_sis' => 'TMP1234']);

        $this->postJson($this->disableUrl($temporary))
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Las cuentas de auxiliares temporales las gestiona el docente desde su examen.'
            );
    }

    public function test_no_se_puede_deshabilitar_a_la_ultima_cuenta_de_administrador_activa(): void
    {
        // Solo la cuenta de sistema (que no cuenta como administradora) puede actuar sin ser una de ellas.
        $this->actAsUserId((string) app(SystemActor::class)->id());

        $this->postJson($this->disableUrl($this->admin))
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede deshabilitar la última cuenta de Administrador activa.');

        $this->assertSame(User::ESTADO_ACTIVO, $this->admin->refresh()->estado);
        $this->assertNull($this->admin->fecha_deshabilitacion);
    }

    public function test_con_otra_administradora_activa_se_puede_deshabilitar_a_una(): void
    {
        $this->createAccount(Role::ADMINISTRADOR);
        $this->actAsUserId((string) app(SystemActor::class)->id());

        $this->postJson($this->disableUrl($this->admin))->assertOk();
    }

    public function test_una_cuenta_sin_rol_se_puede_deshabilitar(): void
    {
        $withoutRole = $this->createAccount();

        $this->postJson($this->disableUrl($withoutRole))->assertOk();
    }

    public function test_habilitar_una_cuenta_activa_o_deshabilitar_una_inactiva_responde_409(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $this->postJson($this->enableUrl($teacher))->assertStatus(409)
            ->assertJsonPath('message', 'La cuenta ya está habilitada.');

        $this->postJson($this->disableUrl($teacher))->assertOk();
        $this->postJson($this->disableUrl($teacher))->assertStatus(409)
            ->assertJsonPath('message', 'La cuenta ya está deshabilitada.');
    }

    public function test_solo_un_administrador_puede_cambiar_el_estado(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);
        $target = $this->createAccount(Role::AUXILIAR);

        $this->actAs($teacher);
        $this->postJson($this->disableUrl($target))->assertForbidden();
        $this->postJson($this->enableUrl($target))->assertForbidden();

        $this->assertSame(User::ESTADO_ACTIVO, $target->refresh()->estado);
    }

    public function test_cada_cambio_queda_en_la_bitacora_con_su_accion(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $this->postJson($this->disableUrl($teacher))->assertOk();
        $this->postJson($this->enableUrl($teacher))->assertOk();

        $entries = DB::table('log')
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->whereIn('accion.operacion', ['DESHABILITAR_CUENTA', 'HABILITAR_CUENTA'])
            ->orderBy('id_log')
            ->get(['accion.operacion', 'log.antiguo_valor', 'log.nuevo_valor', 'log.id_usuario', 'log.tabla_afectada']);

        $this->assertSame(['DESHABILITAR_CUENTA', 'HABILITAR_CUENTA'], $entries->pluck('operacion')->all());
        $this->assertSame([$this->admin->id_usuario, $this->admin->id_usuario], $entries->pluck('id_usuario')->all());
        $this->assertSame('usuario', $entries[0]->tabla_afectada);
        $this->assertSame('ACTIVO', json_decode($entries[0]->antiguo_valor, true)['estado']);
        $this->assertSame('INACTIVO', json_decode($entries[0]->nuevo_valor, true)['estado']);
        $this->assertNotNull(json_decode($entries[0]->nuevo_valor, true)['fecha_deshabilitacion']);

        $this->getJson('/api/bitacora?accion=DESHABILITAR_CUENTA')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_el_listado_filtra_por_estado(): void
    {
        $active = $this->createAccount(Role::DOCENTE);
        $disabled = $this->createAccount(Role::DOCENTE, User::ESTADO_INACTIVO);

        $inactive = $this->getJson('/api/usuarios?per_page=50&estado=INACTIVO')->assertOk()->json('data.*.id_usuario');
        $actives = $this->getJson('/api/usuarios?per_page=50&estado=ACTIVO')->assertOk()->json('data.*.id_usuario');

        $this->assertSame([$disabled->id_usuario], $inactive);
        $this->assertContains($active->id_usuario, $actives);
        $this->assertNotContains($disabled->id_usuario, $actives);
        $this->getJson('/api/usuarios?estado=OTRO')->assertStatus(422);
    }
}
