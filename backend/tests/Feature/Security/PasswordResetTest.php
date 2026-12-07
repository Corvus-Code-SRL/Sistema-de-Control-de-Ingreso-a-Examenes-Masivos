<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\SystemActor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsAuditLogRows;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * Restablecer contraseña: el Administrador entrega una contraseña temporal, la anterior deja de servir, se cierran
 * las sesiones y la persona debe cambiarla al ingresar. La bitácora registra la operación, nunca la contraseña.
 */
class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAuditLogRows;
    use SeedsSecurityAccounts;

    private const NEW_PASSWORD = 'ClaveNueva2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareAuditLog();
    }

    private function resetUrl(User $user): string
    {
        return '/api/usuarios/' . $user->id_usuario . '/restablecer-contrasenia';
    }

    private function login(User $user, string $password)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['cod_sis' => $user->cod_sis, 'password' => $password]);
    }

    public function test_devuelve_una_contrasenia_temporal_y_obliga_a_cambiarla(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $response = $this->postJson($this->resetUrl($teacher))
            ->assertOk()
            ->assertJsonPath('data.id_usuario', $teacher->id_usuario)
            ->assertJsonPath('data.cod_sis', $teacher->cod_sis)
            ->assertJsonPath('data.nombre_completo', $teacher->nombre_completo);

        $password = (string) $response->json('data.contrasenia');

        $this->assertSame((int) config('sciem.auxiliar_temporal.longitud_contrasenia'), strlen($password));

        $teacher->refresh();
        $this->assertTrue($teacher->debe_cambiar_contrasenia);
        $this->assertTrue(Hash::check($password, $teacher->contrasenia));
    }

    public function test_la_contrasenia_anterior_deja_de_servir_y_la_temporal_exige_el_cambio(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $password = (string) $this->postJson($this->resetUrl($teacher))->assertOk()->json('data.contrasenia');

        $this->login($teacher, 'password')->assertStatus(401);

        $token = $this->login($teacher, $password)->assertOk()->sessionToken();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/materias')
            ->assertStatus(403)
            ->assertJsonPath('motivo', 'cambio_de_clave_pendiente');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/cambiar-contrasenia', [
            'contrasenia_actual' => $password,
            'contrasenia_nueva' => self::NEW_PASSWORD,
            'contrasenia_nueva_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->assertFalse($teacher->refresh()->debe_cambiar_contrasenia);
        $this->login($teacher, self::NEW_PASSWORD)->assertOk();
    }

    public function test_cierra_las_sesiones_abiertas_de_la_cuenta(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);
        $token = $this->login($teacher, 'password')->assertOk()->sessionToken();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertOk();

        $this->actAs($this->admin);
        $this->postJson($this->resetUrl($teacher))->assertOk();

        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $teacher->id_usuario)->count());
        $this->assertNotNull(DB::table('sesion')->where('id_usuario', $teacher->id_usuario)->value('hora_salida'));
    }

    public function test_un_administrador_no_puede_restablecer_su_propia_contrasenia(): void
    {
        $this->postJson($this->resetUrl($this->admin))
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'No puede restablecer la contraseña de su propia cuenta. Pídalo a otro administrador.'
            );

        $this->assertFalse((bool) $this->admin->refresh()->debe_cambiar_contrasenia);
    }

    public function test_otro_administrador_si_puede_restablecer_la_de_un_administrador(): void
    {
        $other = $this->createAccount(Role::ADMINISTRADOR);

        $this->postJson($this->resetUrl($other))->assertOk();

        $this->assertTrue($other->refresh()->debe_cambiar_contrasenia);
    }

    public function test_la_cuenta_de_sistema_no_admite_cambios_de_contrasenia(): void
    {
        $system = User::findOrFail((string) app(SystemActor::class)->id());
        $hashBefore = $system->contrasenia;

        $this->postJson($this->resetUrl($system))
            ->assertForbidden()
            ->assertJsonPath('message', 'La cuenta de sistema no admite cambios de contraseña.');

        $this->assertSame($hashBefore, $system->refresh()->contrasenia);
    }

    public function test_las_cuentas_de_auxiliar_temporal_se_excluyen(): void
    {
        $temporary = User::factory()->create(['cod_sis' => 'TMP1234']);

        $this->postJson($this->resetUrl($temporary))
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'La contraseña de un auxiliar temporal la regenera el docente desde su examen.'
            );
    }

    public function test_una_cuenta_deshabilitada_no_se_restablece(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE, User::ESTADO_INACTIVO);

        $this->postJson($this->resetUrl($teacher))
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'La cuenta está deshabilitada. Habilítela antes de restablecer su contraseña.'
            );

        $this->assertFalse((bool) $teacher->refresh()->debe_cambiar_contrasenia);
    }

    public function test_solo_un_administrador_puede_restablecer(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);
        $target = $this->createAccount(Role::AUXILIAR);
        $hashBefore = $target->contrasenia;

        $this->actAs($teacher);
        $this->postJson($this->resetUrl($target))
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo un Administrador puede restablecer contraseñas.');

        $this->assertSame($hashBefore, $target->refresh()->contrasenia);
    }

    public function test_una_cuenta_inexistente_responde_404(): void
    {
        $this->postJson('/api/usuarios/9f0c2d1e-0000-4000-8000-000000000000/restablecer-contrasenia')
            ->assertNotFound();
    }

    public function test_queda_en_la_bitacora_sin_la_contrasenia(): void
    {
        $teacher = $this->createAccount(Role::DOCENTE);

        $password = (string) $this->postJson($this->resetUrl($teacher))->assertOk()->json('data.contrasenia');

        $entry = DB::table('log')
            ->where('id_accion', DB::table('accion')->where('operacion', 'RESTABLECER_CONTRASENIA')->value('id_accion'))
            ->first(['antiguo_valor', 'nuevo_valor', 'id_usuario', 'tabla_afectada']);

        $this->assertNotNull($entry);
        $this->assertSame($this->admin->id_usuario, $entry->id_usuario);
        $this->assertSame('usuario', $entry->tabla_afectada);
        $this->assertStringNotContainsString($password, $entry->antiguo_valor . $entry->nuevo_valor);
        // jsonb no conserva el orden de las claves: se compara sin orden.
        $this->assertEquals(
            [
                'id_usuario' => $teacher->id_usuario,
                'debe_cambiar_contrasenia' => true,
                'contrasenia_restablecida' => true,
            ],
            json_decode($entry->nuevo_valor, true)
        );

        $this->getJson('/api/bitacora?accion=RESTABLECER_CONTRASENIA')->assertOk()->assertJsonCount(1, 'data');
    }
}
