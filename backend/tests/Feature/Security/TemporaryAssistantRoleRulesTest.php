<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use App\Support\SisCode;
use App\Support\SisCodeFormat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * HU-067: el rol «Auxiliar temporal» y su código TMP los reserva el sistema. El Administrador no los asigna, no
 * los ofrece ni los registra, y la cuenta temporal no cambia de rol.
 */
class TemporaryAssistantRoleRulesTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsSecurityAccounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSecurityAccounts();
    }

    private function assign(User $user, string $role)
    {
        return $this->postJson("/api/usuarios/{$user->id_usuario}/rol", ['id_rol' => $this->roleId($role)]);
    }

    public function test_el_rol_existe_y_es_de_ingreso_en_la_puerta(): void
    {
        $this->assertGreaterThan(0, $this->roleId(Role::AUXILIAR_TEMPORAL));
        $this->assertSame([Role::AUXILIAR, Role::AUXILIAR_TEMPORAL], Role::ENTRY_ASSISTANTS);
    }

    public function test_el_catalogo_de_roles_del_administrador_no_ofrece_auxiliar_temporal(): void
    {
        $names = collect($this->getJson('/api/roles')->assertOk()->json('data'))->pluck('nombre_rol');

        $this->assertNotContains(Role::AUXILIAR_TEMPORAL, $names);
        $this->assertCount(4, $names);
    }

    /** @dataProvider everyRole */
    public function test_el_rol_de_una_cuenta_tmp_no_se_puede_cambiar(string $role): void
    {
        $temporary = User::factory()->create(['cod_sis' => 'TMP4821']);
        $this->giveRole($temporary, Role::AUXILIAR_TEMPORAL);

        $this->assign($temporary, $role)
            ->assertStatus(422)
            ->assertJsonPath('errors.id_rol.0', 'El rol de un auxiliar temporal no se puede cambiar.');

        $this->assertDatabaseHas('usuario_rol', [
            'id_usuario' => $temporary->id_usuario,
            'id_rol' => $this->roleId(Role::AUXILIAR_TEMPORAL),
            'fecha_fin' => null,
        ]);
    }

    public function everyRole(): array
    {
        return [
            [Role::ADMINISTRADOR], [Role::DOCENTE], [Role::AUXILIAR], [Role::INVITADO], [Role::AUXILIAR_TEMPORAL],
        ];
    }

    public function test_una_cuenta_con_codigo_sis_nunca_recibe_el_rol_auxiliar_temporal(): void
    {
        $account = User::factory()->create(['cod_sis' => '10452']);
        $this->giveRole($account, Role::DOCENTE);

        $this->assign($account, Role::AUXILIAR_TEMPORAL)
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.id_rol.0',
                'El rol Auxiliar temporal es solo para las cuentas que crea el docente de un examen.'
            );

        $this->assertSame(
            Role::DOCENTE,
            DB::table('usuario_rol')->join('rol', 'rol.id_rol', '=', 'usuario_rol.id_rol')
                ->where('id_usuario', $account->id_usuario)->whereNull('fecha_fin')->value('nombre_rol')
        );
    }

    public function test_no_se_registra_una_cuenta_con_el_rol_auxiliar_temporal(): void
    {
        $this->postJson('/api/usuarios', [
            'cod_sis' => '202312399',
            'id_rol' => $this->roleId(Role::AUXILIAR_TEMPORAL),
            'nombre' => 'Juan',
            'apellido_paterno' => 'Perez',
            'correo' => 'juan.perez@umss.edu',
            'contrasenia_temporal' => 'Temporal2026',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('usuario', ['cod_sis' => '202312399']);
    }

    /** @dataProvider reservedCodes */
    public function test_el_prefijo_tmp_esta_reservado_para_las_cuentas_temporales(string $code): void
    {
        $this->postJson('/api/usuarios', [
            'cod_sis' => $code,
            'nombre' => 'Juan',
            'apellido_paterno' => 'Perez',
            'correo' => 'juan.perez@umss.edu',
            'contrasenia_temporal' => 'Temporal2026',
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.cod_sis.0',
                'Los códigos que empiezan con TMP son de auxiliares temporales y los genera el sistema.'
            );

        $this->assertDatabaseMissing('usuario', ['cod_sis' => strtoupper($code)]);
    }

    public function reservedCodes(): array
    {
        return [['TMP1234'], ['tmp1234'], ['TMP']];
    }

    public function test_el_formato_de_codigo_rechaza_el_prefijo_reservado_en_cualquier_rol(): void
    {
        foreach ([null, Role::DOCENTE, Role::ADMINISTRADOR, Role::AUXILIAR] as $role) {
            $this->assertFalse(SisCodeFormat::isValid('TMP1234', $role), (string) $role);
        }

        $this->assertTrue(SisCodeFormat::isValid('10452', Role::DOCENTE));
    }

    public function test_reconoce_el_codigo_temporal_con_el_prefijo_de_la_configuracion(): void
    {
        $this->assertTrue(SisCode::isTemporary('TMP4821'));
        $this->assertFalse(SisCode::isTemporary('INV4821'));
        $this->assertFalse(SisCode::isTemporary('202312399'));

        config(['sciem.auxiliar_temporal.prefijo' => 'AUX']);

        $this->assertTrue(SisCode::isTemporary('AUX4821'));
        $this->assertFalse(SisCode::isTemporary('TMP4821'));
    }
}
