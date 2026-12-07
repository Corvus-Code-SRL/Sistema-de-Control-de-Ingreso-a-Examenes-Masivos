<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\SystemActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/** La cuenta de sistema no se lista, no se busca, no se consulta y su rol no se modifica. */
class SystemAccountProtectionTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsSecurityAccounts;

    private User $system;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
        $this->system = User::findOrFail((string) app(SystemActor::class)->id());
        $this->useRealAdministrator();
    }

    public function test_la_lista_de_cuentas_no_incluye_la_cuenta_de_sistema(): void
    {
        $ids = $this->getJson('/api/usuarios?per_page=50')->assertOk()->json('data.*.id_usuario');

        $this->assertNotContains($this->system->id_usuario, $ids);
        $this->assertContains($this->administratorId, $ids);
    }

    public function test_la_busqueda_por_nombre_o_codigo_no_encuentra_la_cuenta_de_sistema(): void
    {
        $this->getJson('/api/usuarios?q=System')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/usuarios?q=000000000')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_filtro_por_rol_administrador_no_la_devuelve(): void
    {
        $ids = $this->getJson('/api/usuarios?rol=' . $this->roleId(Role::ADMINISTRADOR))
            ->assertOk()
            ->json('data.*.id_usuario');

        $this->assertSame([$this->administratorId], $ids);
    }

    public function test_el_detalle_de_la_cuenta_de_sistema_responde_404(): void
    {
        $this->getJson('/api/usuarios/' . $this->system->id_usuario)->assertNotFound();
    }

    public function test_no_se_puede_cambiar_el_rol_de_la_cuenta_de_sistema(): void
    {
        $before = DB::table('usuario_rol')->where('id_usuario', $this->system->id_usuario)->count();

        $this->postJson('/api/usuarios/' . $this->system->id_usuario . '/rol', [
            'id_rol' => $this->roleId(Role::DOCENTE),
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta de sistema no admite cambios de rol.');

        $this->assertSame($before, DB::table('usuario_rol')->where('id_usuario', $this->system->id_usuario)->count());
        $this->assertSame(Role::ADMINISTRADOR, $this->system->rolActivo()->nombre_rol);
    }
}
