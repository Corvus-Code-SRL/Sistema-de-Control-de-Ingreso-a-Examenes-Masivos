<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\AuditLog;
use Database\Seeders\ActionSeeder;
use App\Models\Role;
use App\Services\Exams\ExamLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

class ExamTimerTest extends TestCase
{
    use AssignsIncidentRole;
    use DatabaseTransactions;
    use SeedsCollaboratorInvitations;
    use SeedsExamCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();
        $this->travelTo(Carbon::parse('2026-11-17T14:20:00-04:00'));
        $this->actAsTeacher($this->docenteId);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_inicio_persiste_el_mismo_cronometro_y_respeta_el_fin_programado(): void
    {
        $exam = $this->inProgressExam(['ingreso_abierto_en' => now()->subMinutes(30)]);
        $started = $this->postJson($this->url($exam), ['minutos' => 100])->assertOk()
            ->assertJsonPath('data.examen.estado', Exam::EN_CURSO)
            ->assertJsonPath('data.examen.cronometro_iniciado_en', '2026-11-17T18:20:00+00:00')
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T20:00:00+00:00')
            ->json('data.examen');

        $this->travel(3)->minutes();
        $this->postJson($this->url($exam), ['minutos' => 1])->assertStatus(409);
        $this->postJson($this->url($exam), ['minutos' => 100])->assertOk()->assertJsonPath('data.examen', $started);
        $this->getJson('/api/examenes/cronometros')->assertOk()
            ->assertJsonPath('data.examenes.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.examenes.0.cronometro_iniciado_en', $started['cronometro_iniciado_en'])
            ->assertJsonPath('data.examenes.0.cronometro_vence_en', $started['cronometro_vence_en']);
        $this->getJson($this->url($exam))->assertOk()->assertJsonPath('data.examen', $started);

        $fresh = $exam->fresh();
        $this->assertSame(Exam::EN_CURSO, $fresh->estado);
        $this->assertNull($fresh->inicio_real_en);
        $this->assertNull($fresh->fin_real_en);
        $this->assertNotNull($fresh->ingreso_abierto_en);
        $this->assertNull($fresh->ingreso_ordinario_cerrado_en);
    }

    public function test_los_minutos_son_independientes_y_el_ajuste_conserva_el_inicio(): void
    {
        $first = $this->inProgressExam();
        $second = $this->inProgressExam(['nombre_examen' => 'Segundo parcial']);
        $this->postJson($this->url($first), ['minutos' => 20])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T18:40:00+00:00');
        $this->postJson($this->url($second), ['minutos' => 5])->assertOk();

        $this->travel(6)->minutes();
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(2, 'data.examenes')
            ->assertJsonPath('data.examenes.1.estado', Exam::EN_CURSO);
        $this->putJson($this->url($second), ['ajuste_minutos' => 10])->assertOk()
            ->assertJsonPath('data.examen.cronometro_iniciado_en', '2026-11-17T18:20:00+00:00')
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T18:35:00+00:00');
        $this->putJson($this->url($second), ['ajuste_minutos' => 85])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T20:00:00+00:00');
        $this->assertSame('2026-11-17T18:40:00+00:00', $first->fresh()->cronometro_vence_en->utc()->toIso8601String());
        $this->assertNull($second->fresh()->fin_real_en);
    }

    public function test_no_se_puede_acceder_al_cronometro_de_otro_docente(): void
    {
        $exam = $this->inProgressExam();
        $this->postJson($this->url($exam), ['minutos' => 20])->assertOk();

        $this->actAsTeacher($this->otroDocenteId);
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
        $this->getJson($this->url($exam))->assertForbidden()
            ->assertJsonPath('message', 'Solo el docente responsable del examen puede controlar su tiempo');
        $this->postJson($this->url($exam), ['minutos' => 20])->assertForbidden();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertForbidden();
        $this->actAsGuest();
        $this->getJson('/api/examenes/cronometros')->assertUnauthorized();
    }

    public function test_rechaza_minutos_invalidos_y_examenes_fuera_de_plazo(): void
    {
        $exam = $this->inProgressExam();
        $this->postJson($this->url($exam), ['minutos' => 0])->assertUnprocessable();
        $this->postJson($this->url($exam), ['minutos' => 1.5])->assertUnprocessable();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertStatus(409)
            ->assertJsonPath('message', 'Primero debe iniciar el cronómetro.');
        $this->putJson($this->url($exam), ['ajuste_minutos' => 0])->assertUnprocessable();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 1.5])->assertUnprocessable();
        $this->travelTo(Carbon::parse('2026-11-17T16:00:00-04:00'));
        $this->postJson($this->url($exam), ['minutos' => 1])->assertUnprocessable();
        $this->assertNull($exam->fresh()->cronometro_iniciado_en);
    }

    public function test_solo_un_examen_en_curso_permite_iniciar_o_ajustar(): void
    {
        foreach ([Exam::PROGRAMADO, Exam::FINALIZADO, Exam::CANCELADO] as $state) {
            $exam = $this->inProgressExam(['estado' => $state]);
            $message = 'Solo puede controlar el tiempo de un examen en curso.';
            $this->postJson($this->url($exam), ['minutos' => 2])->assertStatus(409)
                ->assertJsonPath('message', $message);
            $this->putJson($this->url($exam), ['ajuste_minutos' => 2])->assertStatus(409)
                ->assertJsonPath('message', $message);
            $this->assertNull($exam->fresh()->cronometro_iniciado_en);
        }
    }

    public function test_el_listado_solo_incluye_examenes_propios_en_curso_aunque_no_tengan_cronometro(): void
    {
        $exam = $this->inProgressExam();
        $this->inProgressExam(['estado' => Exam::PROGRAMADO]);
        $this->inProgressExam(['estado' => Exam::FINALIZADO]);
        $this->inProgressExam(['estado' => Exam::CANCELADO]);
        $this->inProgressExam(['id_usuario_docente' => $this->otroDocenteId]);

        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(1, 'data.examenes')
            ->assertJsonPath('data.examenes.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.examenes.0.cronometro_iniciado_en', null);

        $this->postJson("/api/examenes/{$exam->id_examen}/finalizar")->assertOk();
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
    }

    public function test_un_auxiliar_no_puede_consultar_ni_modificar_cronometros(): void
    {
        $exam = $this->inProgressExam();
        $role = Role::firstOrCreate(
            ['nombre_rol' => Role::AUXILIAR],
            ['descripcion' => 'Auxiliar de docencia', 'estado' => 'ACTIVO']
        );
        DB::table('usuario_rol')->where('id_usuario', $this->docenteId)->update(['id_rol' => $role->id_rol]);

        $this->getJson('/api/examenes/cronometros')->assertForbidden();
        $this->getJson($this->url($exam))->assertForbidden();
        $this->postJson($this->url($exam), ['minutos' => 20])->assertForbidden();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertForbidden();
        $this->assertNull($exam->fresh()->cronometro_iniciado_en);
    }

    public function test_el_cierre_externo_retira_la_cuenta_sin_borrar_sus_marcas(): void
    {
        $exam = $this->inProgressExam();
        $this->postJson($this->url($exam), ['minutos' => 20])->assertOk();
        $this->postJson("/api/examenes/{$exam->id_examen}/finalizar")->assertOk();

        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertStatus(409);
        $this->assertNotNull($exam->fresh()->cronometro_iniciado_en);
        $this->assertNotNull($exam->fresh()->fin_real_en);
    }

    public function test_la_ampliacion_mueve_el_limite_sin_iniciar_ni_sumar_minutos_al_cronometro(): void
    {
        $exam = $this->inProgressExam(['duracion' => 90]);
        $this->travelTo(Carbon::parse('2026-11-17T15:35:00-04:00'));
        $this->postJson($this->url($exam), ['minutos' => 1])->assertUnprocessable();
        $this->postJson("/api/examenes/{$exam->id_examen}/ampliar-horario", [
            'minutos_adicionales' => 15,
        ])->assertOk();

        $this->getJson('/api/examenes/cronometros')->assertOk()
            ->assertJsonPath('data.examenes.0.fin_permitido_en', '2026-11-17T15:45:00-04:00')
            ->assertJsonPath('data.examenes.0.hora_fin', '15:30')
            ->assertJsonPath('data.examenes.0.cronometro_iniciado_en', null)
            ->assertJsonPath('data.examenes.0.cronometro_vence_en', null);
        // El margen de cierre automático (10 minutos más) no forma parte del límite.
        $this->postJson($this->url($exam), ['minutos' => 11])->assertUnprocessable();
        $this->postJson($this->url($exam), ['minutos' => 10])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T19:45:00+00:00');
    }

    public function test_un_cronometro_agotado_se_ajusta_dentro_del_fin_ampliado_con_el_mismo_inicio(): void
    {
        $exam = $this->inProgressExam(['hora_inicio' => '14:00', 'duracion' => 60]);
        $this->travelTo(Carbon::parse('2026-11-17T14:10:00-04:00'));
        $timer = $this->postJson($this->url($exam), ['minutos' => 50])->assertOk()->json('data.examen');
        $this->travelTo(Carbon::parse('2026-11-17T15:02:00-04:00'));
        $this->putJson($this->url($exam), ['ajuste_minutos' => 5])->assertStatus(409);
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);

        $this->postJson("/api/examenes/{$exam->id_examen}/ampliar-horario", [
            'minutos_adicionales' => 20,
        ])->assertOk();
        $this->getJson($this->url($exam))->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', $timer['cronometro_vence_en'])
            ->assertJsonPath('data.examen.fin_permitido_en', '2026-11-17T15:20:00-04:00');
        $this->putJson($this->url($exam), ['ajuste_minutos' => 25])->assertStatus(409);
        $this->putJson($this->url($exam), ['ajuste_minutos' => 15])->assertOk()
            ->assertJsonPath('data.examen.cronometro_iniciado_en', $timer['cronometro_iniciado_en'])
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T19:15:00+00:00');
    }

    public function test_el_auxiliar_lee_el_cronometro_en_su_horario_sin_poder_operarlo(): void
    {
        $exam = $this->inProgressExam();
        $closed = $this->inProgressExam(['nombre_examen' => 'Cerrado']);
        $timer = $this->postJson($this->url($exam), ['minutos' => 20])->assertOk()->json('data.examen');
        $this->postJson($this->url($closed), ['minutos' => 20])->assertOk();
        $this->postJson("/api/examenes/{$closed->id_examen}/finalizar")->assertOk();

        $auxiliary = $this->createTeacherAccount('Ana', 'Rojas', '202611077', $this->calculoId, [
            'rol' => Role::AUXILIAR,
        ]);
        foreach ([$exam, $closed] as $assigned) {
            $assigned->classrooms()->syncWithoutDetaching([$this->aulaId]);
            DB::table('examen_auxiliar')->insert([
                'id_examen' => $assigned->id_examen,
                'id_usuario' => $auxiliary,
                'id_usuario_docente_habilita' => $this->docenteId,
                'fecha_habilitacion' => now(),
                'id_ambiente' => $this->aulaId,
            ]);
        }
        $this->actAsUserId($auxiliary);

        $rows = collect($this->getJson('/api/auxiliar/examenes/horario')->assertOk()->json('data'))
            ->keyBy('id_examen');
        $this->assertSame($timer['cronometro_iniciado_en'], $rows[$exam->id_examen]['cronometro_iniciado_en']);
        $this->assertSame($timer['cronometro_vence_en'], $rows[$exam->id_examen]['cronometro_vence_en']);
        $this->assertNull($rows[$closed->id_examen]['cronometro_iniciado_en']);
        $this->assertNull($rows[$closed->id_examen]['cronometro_vence_en']);
        $this->assertArrayNotHasKey('carrera', $rows[$exam->id_examen]);

        $this->getJson($this->url($exam))->assertForbidden();
        $this->postJson($this->url($exam), ['minutos' => 20])->assertForbidden();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 30])->assertForbidden();
    }

    public function test_el_cierre_automatico_retira_el_cronometro_y_conserva_sus_fechas(): void
    {
        $exam = $this->inProgressExam();
        $timer = $this->postJson($this->url($exam), ['minutos' => 20])->assertOk()->json('data.examen');
        $this->travelTo(Carbon::parse('2026-11-17T16:10:00-04:00'));

        $this->assertSame(1, app(ExamLifecycleService::class)->finishExpired());
        $this->assertTrue($exam->fresh()->fin_automatico);
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
        $this->postJson($this->url($exam), ['minutos' => 20])->assertStatus(409);
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertStatus(409);
        $this->getJson($this->url($exam))->assertOk()
            ->assertJsonPath('data.examen.estado', Exam::FINALIZADO)
            ->assertJsonPath('data.examen.cronometro_iniciado_en', $timer['cronometro_iniciado_en'])
            ->assertJsonPath('data.examen.cronometro_vence_en', $timer['cronometro_vence_en']);
    }

    public function test_un_examen_cancelado_no_aparece_ni_acepta_operaciones_de_cronometro(): void
    {
        $exam = $this->inProgressExam(['estado' => Exam::PROGRAMADO]);
        $this->postJson("/api/examenes/{$exam->id_examen}/cancelar")
            ->assertOk()->assertJsonPath('data.estado', Exam::CANCELADO);
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
        $this->postJson($this->url($exam), ['minutos' => 10])->assertStatus(409);
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertStatus(409);
    }

    public function test_rechaza_excesos_sin_cambiar_fechas_y_acepta_el_limite_exacto(): void
    {
        $exam = $this->inProgressExam();
        $message = 'El tiempo solicitado excede el límite disponible';
        $this->postJson($this->url($exam), ['minutos' => 101])->assertUnprocessable()
            ->assertJsonValidationErrors('minutos')->assertJsonPath('errors.minutos.0', $message)
            ->assertJsonPath('message', $message);
        $this->assertNull($exam->fresh()->cronometro_iniciado_en);
        $this->postJson($this->url($exam), ['minutos' => 100])->assertOk();
        $this->travel(2)->minutes();
        $before = $exam->fresh()->cronometro_vence_en;
        $this->putJson($this->url($exam), ['ajuste_minutos' => 1])->assertStatus(409)
            ->assertJsonPath('message', $message . '. Para dar más tiempo, amplíe el horario del examen.');
        $this->putJson($this->url($exam), ['ajuste_minutos' => -100])->assertStatus(409)
            ->assertJsonPath('message', 'El cronómetro no puede quedar por debajo del tiempo ya transcurrido.');
        $this->assertTrue($before->equalTo($exam->fresh()->cronometro_vence_en));
        $this->putJson($this->url($exam), ['ajuste_minutos' => -10])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T19:50:00+00:00');
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T20:00:00+00:00');
        $this->travelTo(Carbon::parse('2026-11-17T20:00:00Z'));
        $this->putJson($this->url($exam), ['ajuste_minutos' => -1])->assertStatus(409);
    }

    public function test_el_limite_original_cruza_medianoche_sin_depender_de_hora_fin(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18T00:00:00-04:00'));
        $exam = $this->inProgressExam(['hora_inicio' => '23:00', 'hora_fin' => null]);
        $this->postJson($this->url($exam), ['minutos' => 61])->assertUnprocessable();
        $this->postJson($this->url($exam), ['minutos' => 60])->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-18T05:00:00+00:00');
    }

    public function test_un_colaborador_no_puede_operar_el_cronometro_ajeno(): void
    {
        $exam = $this->inProgressExam();
        DB::table('grupo_examen')->insert(['id_examen' => $exam->id_examen, 'id_grupo' => $this->grupoAjenoId]);
        $this->actAsTeacher($this->otroDocenteId);
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(0, 'data.examenes');
        $this->getJson($this->url($exam))->assertForbidden();
        $this->postJson($this->url($exam), ['minutos' => 10])->assertForbidden();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 10])->assertForbidden();
    }

    public function test_el_invitado_propietario_controla_el_cronometro_de_su_examen(): void
    {
        $exam = $this->inProgressExam();
        $role = Role::firstOrCreate(['nombre_rol' => Role::INVITADO], ['estado' => 'ACTIVO']);
        DB::table('usuario_rol')->where('id_usuario', $this->docenteId)->update(['id_rol' => $role->id_rol]);
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(1, 'data.examenes');
        $this->postJson($this->url($exam), ['minutos' => 10])->assertOk();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 20])->assertOk();
    }

    public function test_audita_inicio_y_ajuste_sin_duplicar_reintentos_ni_rechazos(): void
    {
        $this->seed(ActionSeeder::class);
        $startId = DB::table('accion')->where('operacion', 'INICIAR_CRONOMETRO')->value('id_accion');
        $adjustId = DB::table('accion')->where('operacion', 'AJUSTAR_CRONOMETRO')->value('id_accion');
        $this->assertNotNull($startId);
        $this->assertSame($startId + 1, $adjustId);
        $exam = $this->inProgressExam();
        $this->postJson($this->url($exam), ['minutos' => 10])->assertOk();
        $this->postJson($this->url($exam), ['minutos' => 10])->assertOk();
        $this->postJson($this->url($exam), ['minutos' => 20])->assertStatus(409);
        $this->putJson($this->url($exam), ['ajuste_minutos' => 101])->assertStatus(409);
        $this->travel(11)->minutes();
        $this->putJson($this->url($exam), ['ajuste_minutos' => 20])->assertOk();
        $logs = AuditLog::whereIn('id_accion', [$startId, $adjustId])->orderBy('id_log')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([$startId, $adjustId], $logs->pluck('id_accion')->all());
        $this->assertSame($this->docenteId, $logs[0]->id_usuario);
        $this->assertSame('examen', $logs[0]->tabla_afectada);
        $this->assertNull($logs[0]->antiguo_valor['cronometro_iniciado_en']);
        $this->assertSame($exam->id_examen, $logs[1]->nuevo_valor['id_examen']);
        $this->assertSame($logs[0]->nuevo_valor, $logs[1]->antiguo_valor);
        $this->assertNotSame($logs[1]->antiguo_valor['cronometro_vence_en'], $logs[1]->nuevo_valor['cronometro_vence_en']);
    }

    private function inProgressExam(array $overrides = []): Exam
    {
        return $this->createExam(array_merge([
            'fecha' => '2026-11-17',
            'hora_inicio' => '14:00',
            'duracion' => 120,
            'estado' => Exam::EN_CURSO,
        ], $overrides));
    }

    private function url(Exam $exam): string
    {
        return "/api/examenes/{$exam->id_examen}/cronometro";
    }
}
