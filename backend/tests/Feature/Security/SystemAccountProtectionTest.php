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

    /** @return array<string, array{0: ?string}> */
    public function systemAccountsVariable(): array
    {
        return [
            'sin definir' => [null],
            'vacía' => [''],
            'con otro código' => ['ADM0000X'],
        ];
    }

    /** @dataProvider systemAccountsVariable */
    public function test_la_variable_de_entorno_no_quita_la_proteccion_de_la_cuenta_de_sistema(?string $value): void
    {
        $this->loadSystemAccountsWith($value);

        $url = '/api/usuarios/' . $this->system->id_usuario;
        $row = fn () => (array) DB::table('usuario')->where('id_usuario', $this->system->id_usuario)->first();
        $roles = fn () => DB::table('usuario_rol')->where('id_usuario', $this->system->id_usuario)->count();
        $before = [$row(), $roles()];

        $this->postJson($url . '/restablecer-contrasenia')
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta de sistema no admite cambios de contraseña.');
        $this->postJson($url . '/rol', ['id_rol' => $this->roleId(Role::DOCENTE)])
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta de sistema no admite cambios de rol.');

        foreach (['/deshabilitar', '/habilitar'] as $action) {
            $this->postJson($url . $action)
                ->assertForbidden()
                ->assertJsonPath('message', 'La cuenta de sistema no puede habilitarse ni deshabilitarse.');
        }

        $this->assertSame($before, [$row(), $roles()]);

        if ($value !== null && $value !== '') {
            $this->assertContains($value, config('sciem.cuentas_sistema'));
        }
    }

    /** Vuelve a leer config/sciem.php con SCIEM_CUENTAS_SISTEMA en el valor dado (null: sin definir). */
    private function loadSystemAccountsWith(?string $value): void
    {
        $name = 'SCIEM_CUENTAS_SISTEMA';
        $original = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];

        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);

        if ($value !== null) {
            $_SERVER[$name] = $value;
        }

        config(['sciem.cuentas_sistema' => (require config_path('sciem.php'))['cuentas_sistema']]);

        unset($_SERVER[$name]);

        if ($original[0] !== null) {
            $_SERVER[$name] = $original[0];
        }

        if ($original[1] !== null) {
            $_ENV[$name] = $original[1];
        }

        if ($original[2] !== false) {
            putenv($name . '=' . $original[2]);
        }
    }
}
