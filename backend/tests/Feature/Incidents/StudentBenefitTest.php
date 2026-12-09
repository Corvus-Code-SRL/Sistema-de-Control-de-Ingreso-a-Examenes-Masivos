<?php

namespace Tests\Feature\Incidents;

use App\Models\Exam;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsInProgressExam;
use Tests\TestCase;

/**
 * HU-057: «Registrar estudiante con beneficio». Solo estudiantes presentes de un examen en curso, un beneficio por
 * estudiante y examen, sin eliminación, con el mismo alcance que las incidencias.
 */
class StudentBenefitTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsInProgressExam;
    use AssignsIncidentRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedInProgressExam();
    }

    private function contextUrl(): string
    {
        return '/api/beneficios/examenes/' . $this->progressExam->id_examen . '/contexto';
    }

    private function attendance(array $changes): void
    {
        DB::table('examen_estudiante')->where('id_examen', $this->progressExam->id_examen)
            ->where('id_estudiante', $this->progressStudent->id_estudiante)->update($changes);
    }

    private function asInvited(): void
    {
        DB::table('usuario_rol')->where('id_usuario', $this->docenteId)->whereNull('fecha_fin')
            ->update(['fecha_fin' => now()]);
        DB::table('usuario')->where('id_usuario', $this->docenteId)->update(['cod_sis' => 'INV4821']);
        $this->assignRole($this->docenteId, Role::INVITADO);
        $this->actAsUserId($this->docenteId);
    }

    private function actAsRole(string $roleName): void
    {
        DB::table('usuario_rol')->where('id_usuario', $this->otroDocenteId)->update([
            'id_rol' => Role::query()->where('nombre_rol', $roleName)->value('id_rol'),
        ]);
        $this->actingAs(User::query()->findOrFail($this->otroDocenteId));
    }

    private function asTemporary(?int $roomId): void
    {
        DB::table('usuario_rol')->where('id_usuario', $this->otroDocenteId)->update(['fecha_fin' => now()]);
        DB::table('usuario')->where('id_usuario', $this->otroDocenteId)->update(['cod_sis' => 'TMP1234']);
        $this->assignRole($this->otroDocenteId, Role::AUXILIAR_TEMPORAL);
        DB::table('examen_auxiliar')->insert([
            'id_examen' => $this->progressExam->id_examen,
            'id_usuario' => $this->otroDocenteId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $roomId,
            'tipo' => 'TEMPORAL',
        ]);
        $this->actingAs(User::query()->findOrFail($this->otroDocenteId));
    }

    public function test_el_docente_registra_el_beneficio_y_queda_su_firma_y_hora(): void
    {
        $this->postJson($this->benefitUrl())
            ->assertCreated()
            ->assertJsonPath('mensaje', 'Beneficio registrado')
            ->assertJsonPath('data.id_examen', (int) $this->progressExam->id_examen)
            ->assertJsonPath('data.id_estudiante', (int) $this->progressStudent->id_estudiante);

        $row = DB::table('estudiante_beneficio')->first();
        $this->assertSame($this->docenteId, $row->id_usuario_otorgante);
        $this->assertNotNull($row->registrado_en);
        $this->assertDatabaseHas('log', [
            'id_usuario' => $this->docenteId,
            'tabla_afectada' => 'estudiante_beneficio',
            'id_accion' => DB::table('accion')->where('operacion', 'REGISTRAR_ESTUDIANTE_BENEFICIO')->value('id_accion'),
        ]);
    }

    public function test_un_estudiante_con_retraso_tambien_puede_tener_beneficio(): void
    {
        $this->attendance(['estado_ingreso' => 'CON_RETRASO']);

        $this->postJson($this->benefitUrl())->assertCreated();
    }

    public function test_el_beneficio_es_unico_por_examen_y_estudiante(): void
    {
        $this->postJson($this->benefitUrl())->assertCreated();
        $this->postJson($this->benefitUrl())->assertStatus(409)
            ->assertJsonPath('message', 'El estudiante ya tiene un beneficio registrado en este examen.');

        $this->assertSame(1, DB::table('estudiante_beneficio')->count());
    }

    public function test_no_hay_forma_de_eliminar_el_beneficio(): void
    {
        $this->postJson($this->benefitUrl())->assertCreated();

        $this->assertContains(
            $this->deleteJson($this->benefitUrl())->status(),
            [404, 405]
        );
        $this->assertSame(1, DB::table('estudiante_beneficio')->count());
    }

    public function test_un_estudiante_ausente_o_sin_ingreso_no_recibe_beneficio(): void
    {
        $this->attendance([
            'estado_ingreso' => 'NO_INGRESO', 'hora_ingreso' => null,
            'id_usuario_controlador' => null, 'registrado_en' => null,
        ]);
        $this->postJson($this->benefitUrl())->assertStatus(409);

        DB::table('examen_estudiante')->where('id_examen', $this->progressExam->id_examen)->delete();
        $this->postJson($this->benefitUrl())->assertStatus(409);
        $this->assertSame(0, DB::table('estudiante_beneficio')->count());
    }

    public function test_un_estudiante_retirado_no_recibe_beneficio(): void
    {
        $this->attendance(['expulsado_en' => '2026-10-27 12:30:00+00:00']);

        $this->postJson($this->benefitUrl())->assertStatus(409);
    }

    /** @dataProvider closedStates */
    public function test_solo_se_registra_con_el_examen_en_curso(string $state): void
    {
        $this->progressExam->update(['estado' => $state]);

        $this->postJson($this->benefitUrl())->assertStatus(409);
        $this->assertSame(0, DB::table('estudiante_beneficio')->count());
    }

    public static function closedStates(): array
    {
        return [[Exam::PROGRAMADO], [Exam::FINALIZADO]];
    }

    public function test_el_docente_invitado_lo_registra_en_su_examen(): void
    {
        $this->asInvited();

        $this->postJson($this->benefitUrl())->assertCreated();
        $this->getJson('/api/beneficios/examenes')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_el_auxiliar_solo_registra_en_su_ambiente(): void
    {
        $this->actAsInProgressAssistant($this->otraAulaId);
        $this->postJson($this->benefitUrl())->assertForbidden();
        $this->assertSame(0, DB::table('estudiante_beneficio')->count());

        DB::table('examen_auxiliar')->where('id_usuario', $this->otroDocenteId)
            ->update(['id_ambiente' => $this->aulaId]);
        $this->postJson($this->benefitUrl())->assertCreated();
        $this->assertSame($this->otroDocenteId, DB::table('estudiante_beneficio')->value('id_usuario_otorgante'));
    }

    public function test_el_auxiliar_temporal_registra_en_su_examen_y_ambiente(): void
    {
        $this->asTemporary($this->aulaId);

        $this->postJson($this->benefitUrl())->assertCreated();
        $this->assertSame($this->otroDocenteId, DB::table('estudiante_beneficio')->value('id_usuario_otorgante'));
    }

    public function test_el_auxiliar_temporal_de_otro_ambiente_no_puede_registrar(): void
    {
        $this->asTemporary($this->otraAulaId);

        $this->postJson($this->benefitUrl())->assertForbidden();
    }

    public function test_otro_docente_el_administrador_y_el_invitado_sin_sesion_no_pueden(): void
    {
        $this->actingAs(User::query()->findOrFail($this->otroDocenteId));
        $this->postJson($this->benefitUrl())->assertForbidden();
        $this->getJson($this->contextUrl())->assertForbidden();
        $this->getJson('/api/beneficios/examenes')->assertOk()->assertJsonCount(0, 'data');

        $this->actAsRole(Role::ADMINISTRADOR);
        $this->postJson($this->benefitUrl())->assertForbidden();
        $this->getJson('/api/beneficios/examenes')->assertForbidden();

        $this->actAsGuest();
        $this->postJson($this->benefitUrl())->assertUnauthorized();
    }

    public function test_el_contexto_marca_quien_ya_tiene_beneficio_y_quien_lo_otorgo(): void
    {
        $this->getJson($this->contextUrl())->assertOk()
            ->assertJsonPath('data.estudiantes.0.beneficio', null);

        $this->postJson($this->benefitUrl())->assertCreated();

        $response = $this->getJson($this->contextUrl())->assertOk()
            ->assertJsonPath('data.examen.id_examen', (int) $this->progressExam->id_examen);
        $benefit = $response->json('data.estudiantes.0.beneficio');
        $teacher = User::query()->findOrFail($this->docenteId);

        $this->assertStringContainsString($teacher->nombre, $benefit['otorgante']);
        $this->assertNotNull($benefit['registrado_en']);
    }

    public function test_un_examen_inexistente_o_con_ids_invalidos_responde_404(): void
    {
        $this->getJson('/api/beneficios/examenes/abc/contexto')->assertNotFound();
        $this->postJson('/api/examenes/1234567890/estudiantes/1/beneficios')->assertNotFound();
    }
}
