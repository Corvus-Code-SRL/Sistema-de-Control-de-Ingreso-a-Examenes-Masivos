<?php

namespace Tests\Feature\Exams\TemporaryAssistants;

use App\Models\Role;
use App\Models\TemporaryAssistant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067: el Administrador ve las cuentas temporales como cualquier otra, marcadas como tales y con su examen y su
 * vencimiento. Es una vista de solo lectura: ni cambia su rol ni las reactiva.
 */
class TemporaryAccountsListTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private string $adminId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();

        $admin = User::create([
            'nombre' => 'Admin',
            'apellido_paterno' => 'Sistema',
            'correo' => 'admin.hu067@umss.edu',
            'contrasenia' => Hash::make('x'),
            'cod_sis' => 'ADM0067',
            'estado' => User::ESTADO_ACTIVO,
        ]);
        DB::table('usuario_rol')->insert([
            'id_usuario' => $admin->id_usuario,
            'id_rol' => Role::where('nombre_rol', Role::ADMINISTRADOR)->value('id_rol'),
            'fecha_inicio' => now()->subDay(),
        ]);
        $this->adminId = $admin->id_usuario;
        $this->actAsUserId($this->adminId);
    }

    /** @return \Illuminate\Support\Collection<string, array<string, mixed>> */
    private function accounts()
    {
        return collect($this->getJson('/api/usuarios?por_pagina=100')->assertOk()->json('data'))
            ->keyBy('id_usuario');
    }

    public function test_marca_la_cuenta_temporal_con_su_examen_y_su_vencimiento(): void
    {
        $exam = $this->createExam(['nombre_examen' => 'Parcial de Cálculo'], [$this->aulaId]);
        $user = $this->createTemporaryAssistant((int) $exam->id_examen);

        $account = $this->accounts()[$user->id_usuario];

        $this->assertTrue($account['es_temporal']);
        $this->assertSame(Role::AUXILIAR_TEMPORAL, $account['rol']['nombre_rol']);
        $this->assertSame((int) $exam->id_examen, $account['temporal']['id_examen']);
        $this->assertSame('Parcial de Cálculo', $account['temporal']['nombre_examen']);
        $this->assertSame('ACTIVO', $account['temporal']['estado']);
        $this->assertStringStartsWith(
            $exam->fecha->toDateString() . 'T23:59:59-04:00',
            $account['temporal']['vence_en']
        );
        foreach (['ci', 'contrasenia', 'telefono'] as $private) {
            $this->assertArrayNotHasKey($private, $account);
            $this->assertArrayNotHasKey($private, $account['temporal']);
        }
    }

    public function test_las_demas_cuentas_no_traen_datos_temporales(): void
    {
        $account = $this->accounts()[$this->docenteId];

        $this->assertFalse($account['es_temporal']);
        $this->assertNull($account['temporal']);
    }

    public function test_muestra_el_estado_y_el_motivo_de_una_cuenta_cerrada(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $deactivated = $this->createTemporaryAssistant((int) $exam->id_examen, null, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_EXAM_CANCELLED,
        ], User::ESTADO_INACTIVO);

        $account = $this->accounts()[$deactivated->id_usuario];

        $this->assertSame('DESACTIVADO', $account['temporal']['estado']);
        $this->assertSame('Examen cancelado', $account['temporal']['motivo_fin_etiqueta']);
        $this->assertSame(User::ESTADO_INACTIVO, $account['estado']);
    }

    public function test_el_detalle_incluye_el_bloque_temporal(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $user = $this->createTemporaryAssistant((int) $exam->id_examen);

        $this->getJson("/api/usuarios/{$user->id_usuario}")
            ->assertOk()
            ->assertJsonPath('data.es_temporal', true)
            ->assertJsonPath('data.temporal.id_examen', (int) $exam->id_examen);
    }

    public function test_no_se_le_puede_cambiar_el_rol_ni_asignar_otro(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $user = $this->createTemporaryAssistant((int) $exam->id_examen);
        $teacherRole = Role::where('nombre_rol', Role::DOCENTE)->value('id_rol');

        $this->postJson("/api/usuarios/{$user->id_usuario}/rol", ['id_rol' => $teacherRole])->assertStatus(422);

        $this->assertSame(
            Role::AUXILIAR_TEMPORAL,
            $user->fresh()->activeRoles()->sole()->nombre_rol
        );
    }
}
