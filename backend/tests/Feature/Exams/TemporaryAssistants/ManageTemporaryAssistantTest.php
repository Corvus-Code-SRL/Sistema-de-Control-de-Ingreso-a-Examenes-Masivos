<?php

namespace Tests\Feature\Exams\TemporaryAssistants;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\TemporaryAssistant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067, criterios 8 a 12: el docente desactiva o regenera la contraseña de un auxiliar temporal, cancelar el
 * examen cierra sus cuentas y la lista muestra cada una con su vencimiento y su estado.
 */
class ManageTemporaryAssistantTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->actAsTeacher($this->docenteId);
        $this->exam = $this->createExam([], [$this->aulaId, $this->otraAulaId]);
    }

    /** Otra hora que la del examen de la preparación, para que no choquen horario ni ambientes. */
    private function examPayload(array $overrides = []): array
    {
        return $this->validPayload(array_merge(['hora_inicio' => '15:00'], $overrides));
    }

    private function url(string $suffix = '', ?Exam $exam = null): string
    {
        return '/api/examenes/' . ($exam ?? $this->exam)->id_examen . '/auxiliares-temporales' . $suffix;
    }

    public function test_criterio_8_desactivar_cierra_la_cuenta_y_corta_el_acceso_de_inmediato(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $token = $this->loginAs($user->cod_sis)->sessionToken();
        $this->actAsTeacher($this->docenteId);

        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))
            ->assertOk()
            ->assertJsonPath('mensaje', 'Auxiliar temporal desactivado.');

        $profile = TemporaryAssistant::findOrFail($user->id_usuario);

        $this->assertSame(TemporaryAssistant::END_DEACTIVATED, $profile->motivo_fin);
        $this->assertNotNull($profile->fecha_fin);
        $this->assertSame(User::ESTADO_INACTIVO, $user->fresh()->estado);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $user->id_usuario)->count());
        $this->withBearer($token)->getJson('/api/auxiliar/examenes')->assertStatus(401);
        $this->loginAs($user->cod_sis)->assertStatus(403)->assertJsonPath('motivo', 'cuenta_temporal_vencida');

        $audit = AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->sole();
        $this->assertSame($this->docenteId, $audit->id_usuario);
    }

    public function test_una_cuenta_desactivada_no_se_desactiva_ni_se_regenera_de_nuevo(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);

        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))->assertOk();

        foreach (['desactivar', 'regenerar-contrasenia'] as $action) {
            $this->postJson($this->url("/{$user->id_usuario}/{$action}"))
                ->assertStatus(409)
                ->assertJsonPath(
                    'message',
                    'Este auxiliar temporal ya no está vigente: su cuenta no admite más cambios.'
                );
        }

        $this->assertSame(1, AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->count());
    }

    public function test_regenerar_la_contrasena_no_se_cachea(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);

        $response = $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia"))->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertHeader('Pragma', 'no-cache');
    }

    public function test_criterio_9_regenerar_entrega_una_contrasena_nueva_y_invalida_la_anterior(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $oldToken = $this->loginAs($user->cod_sis)->sessionToken();
        $this->actAsTeacher($this->docenteId);

        $response = $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia"))
            ->assertOk()
            ->assertJsonPath('data.cod_sis', $user->cod_sis);
        $newPassword = $response->json('data.contrasenia');

        $this->assertNotSame($this->temporaryPassword, $newPassword);
        $this->assertSame(10, strlen($newPassword));
        $this->loginAs($user->cod_sis, $this->temporaryPassword)->assertStatus(401);
        $this->withBearer($oldToken)->getJson('/api/auxiliar/examenes')->assertStatus(401);
        $this->loginAs($user->cod_sis, $newPassword)
            ->assertOk()
            ->assertJsonPath('data.usuario.debe_cambiar_contrasenia', false);

        $audit = AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->sole();
        $this->assertStringNotContainsString($newPassword, json_encode($audit->toArray()));
        $this->assertSame(0, DB::table('usuario')->where('contrasenia', $newPassword)->count());
    }

    public function test_regenerar_o_desactivar_exige_ser_el_dueno_y_una_cuenta_de_este_examen(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $other = $this->createExam(['nombre_examen' => 'Otro'], [$this->aulaId]);

        $this->postJson($this->url("/{$user->id_usuario}/desactivar", $other))->assertNotFound();
        $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia", $other))->assertNotFound();
        $this->postJson($this->url('/' . $this->mariaId . '/desactivar'))->assertNotFound();

        $this->actAsTeacher($this->otroDocenteId);
        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))->assertForbidden();
        $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia"))->assertForbidden();

        $this->assertNull(TemporaryAssistant::findOrFail($user->id_usuario)->fecha_fin);
    }

    public function test_un_examen_finalizado_no_admite_cambios_en_sus_cuentas(): void
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $this->putExamInState((int) $this->exam->id_examen, Exam::FINALIZADO);

        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))->assertStatus(409);
        $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia"))->assertStatus(409);
    }

    public function test_criterio_10_cancelar_el_examen_desactiva_sus_cuentas_con_el_motivo(): void
    {
        $first = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $second = $this->createTemporaryAssistant((int) $this->exam->id_examen, $this->otraAulaId);
        $token = $this->loginAs($first->cod_sis)->sessionToken();
        $this->actAsTeacher($this->docenteId);

        $this->postJson("/api/examenes/{$this->exam->id_examen}/cancelar")->assertOk();

        foreach ([$first, $second] as $user) {
            $profile = TemporaryAssistant::findOrFail($user->id_usuario);

            $this->assertSame(TemporaryAssistant::END_EXAM_CANCELLED, $profile->motivo_fin);
            $this->assertSame(User::ESTADO_INACTIVO, $user->fresh()->estado);
        }

        $this->withBearer($token)->getJson('/api/auxiliar/examenes')->assertStatus(401);
        $this->loginAs($first->cod_sis)->assertStatus(403)->assertJsonPath('motivo', 'cuenta_temporal_vencida');
        $this->assertSame(
            2,
            AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->count()
        );
    }

    public function test_cancelar_un_examen_sin_temporales_sigue_funcionando(): void
    {
        $this->postJson("/api/examenes/{$this->exam->id_examen}/cancelar")->assertOk();

        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->count());
    }

    public function test_criterio_11_la_lista_muestra_cada_cuenta_con_su_vencimiento_y_estado(): void
    {
        $examId = (int) $this->exam->id_examen;
        $active = $this->createTemporaryAssistant($examId, $this->aulaId);
        $deactivated = $this->createTemporaryAssistant($examId, $this->otraAulaId, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ], 'INACTIVO');
        $expired = $this->createTemporaryAssistant($examId, $this->aulaId, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_EXPIRED,
        ], 'INACTIVO');

        $data = $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.estado', Exam::PROGRAMADO)
            ->assertJsonPath('data.nombre_examen', $this->exam->nombre_examen)
            ->assertJsonPath('data.editable', true)
            ->assertJsonCount(2, 'data.ambientes')
            ->assertJsonCount(3, 'data.auxiliares')
            ->json('data.auxiliares');

        $byId = collect($data)->keyBy('id_usuario');

        $this->assertSame('ACTIVO', $byId[$active->id_usuario]['estado']);
        $this->assertSame('DESACTIVADO', $byId[$deactivated->id_usuario]['estado']);
        $this->assertSame('Desactivado por el docente', $byId[$deactivated->id_usuario]['motivo_fin_etiqueta']);
        $this->assertSame('VENCIDO', $byId[$expired->id_usuario]['estado']);
        $this->assertSame('692B', $byId[$deactivated->id_usuario]['ambiente']['nro_aula']);
        $this->assertSame($active->cod_sis, $byId[$active->id_usuario]['cod_sis']);
        $this->assertStringStartsWith(
            $this->exam->fecha->toDateString() . 'T23:59:59-04:00',
            $byId[$active->id_usuario]['vence_en']
        );
        $this->assertArrayNotHasKey('contrasenia', $byId[$active->id_usuario]);
        $this->assertArrayNotHasKey('telefono', $byId[$active->id_usuario]);
    }

    public function test_criterio_12_un_examen_terminado_se_lista_de_solo_lectura(): void
    {
        $this->createTemporaryAssistant((int) $this->exam->id_examen);
        $this->putExamInState((int) $this->exam->id_examen, Exam::FINALIZADO);

        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.estado', Exam::FINALIZADO)
            ->assertJsonPath('data.editable', false)
            ->assertJsonCount(1, 'data.auxiliares');
    }

    public function test_una_cuenta_vencida_por_la_hora_figura_vencida_aunque_la_tarea_no_haya_corrido(): void
    {
        $past = $this->createExam(['fecha' => now()->subDays(2)->toDateString()], [$this->aulaId]);
        $user = $this->createTemporaryAssistant((int) $past->id_examen);

        $this->getJson($this->url('', $past))
            ->assertOk()
            ->assertJsonPath('data.auxiliares.0.id_usuario', $user->id_usuario)
            ->assertJsonPath('data.auxiliares.0.estado', 'VENCIDO');
    }

    public function test_cambiar_la_fecha_del_examen_mueve_el_vencimiento(): void
    {
        $examId = $this->postJson('/api/examenes', $this->examPayload(['ambientes' => [$this->aulaId]]))
            ->assertCreated()
            ->json('data.id_examen');
        $exam = Exam::findOrFail($examId);
        $id = $this->postJson($this->url('', $exam), [
            'nombre' => 'Rosa', 'apellidos' => 'Aguilar', 'ci' => '8456123',
        ])->assertCreated()->json('data.id_usuario');

        $newDate = $this->futureDate(10);
        $this->putJson("/api/examenes/{$examId}", $this->examPayload([
            'fecha' => $newDate,
            'ambientes' => [$this->aulaId],
        ]))->assertOk();

        $this->getJson($this->url('', $exam))
            ->assertJsonPath('data.auxiliares.0.id_usuario', $id)
            ->assertJsonPath('data.auxiliares.0.estado', 'ACTIVO');
        $this->assertStringStartsWith(
            $newDate . 'T23:59:59',
            $this->getJson($this->url('', $exam))->json('data.auxiliares.0.vence_en')
        );
    }

    public function test_quitar_del_examen_un_ambiente_con_un_temporal_vigente_responde_422(): void
    {
        $examId = $this->postJson(
            '/api/examenes',
            $this->examPayload(['ambientes' => [$this->aulaId, $this->otraAulaId]])
        )->assertCreated()->json('data.id_examen');
        $user = $this->createTemporaryAssistant($examId, $this->aulaId);

        $this->putJson("/api/examenes/{$examId}", $this->examPayload(['ambientes' => [$this->otraAulaId]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ambientes']);

        $this->assertSame(
            $this->aulaId,
            (int) DB::table('examen_auxiliar')->where('id_usuario', $user->id_usuario)->value('id_ambiente')
        );
        $this->assertSame(2, DB::table('examen_ambiente')->where('id_examen', $examId)->count());
    }

    public function test_quitar_un_ambiente_donde_el_temporal_ya_esta_desactivado_si_se_permite(): void
    {
        $examId = $this->postJson(
            '/api/examenes',
            $this->examPayload(['ambientes' => [$this->aulaId, $this->otraAulaId]])
        )->assertCreated()->json('data.id_examen');
        $user = $this->createTemporaryAssistant($examId, $this->aulaId, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ], 'INACTIVO');

        $this->putJson("/api/examenes/{$examId}", $this->examPayload(['ambientes' => [$this->otraAulaId]]))
            ->assertOk();

        $this->assertNull(DB::table('examen_auxiliar')->where('id_usuario', $user->id_usuario)->value('id_ambiente'));
    }
}
