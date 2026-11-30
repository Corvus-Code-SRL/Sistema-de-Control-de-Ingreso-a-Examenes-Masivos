<?php

namespace Tests\Feature\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Services\Exams\ExamLifecycleService;
use App\Services\Exams\ExamScheduleConflictService;
use App\Services\Exams\ExamTimingService;
use App\Services\Security\AuditLogQueryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

class ExtendExamScheduleTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();
        Carbon::setTestNow(Carbon::parse('2026-11-17T14:04:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_amplia_una_vez_desde_el_fin_programado_y_audita_sin_reabrir_ingreso(): void
    {
        $closedAt = Carbon::parse('2026-11-17T13:40:00Z');
        $exam = $this->createExam([
            'fecha' => '2026-11-17',
            'estado' => Exam::EN_CURSO,
            'hora_inicio' => '09:00',
            'duracion' => 60,
            'ingreso_abierto_en' => $closedAt->copy()->subMinutes(30),
            'ingreso_ordinario_cerrado_en' => $closedAt,
        ], [$this->aulaId]);

        $this->extendExam($exam)->assertOk()
            ->assertJsonPath('data.hora_fin', '10:00')
            ->assertJsonPath('data.inicio_programado', '2026-11-17T09:00:00-04:00')
            ->assertJsonPath('data.fin_programado_en', '2026-11-17T10:00:00-04:00')
            ->assertJsonPath('data.fin_efectivo_en', '2026-11-17T10:20:00-04:00')
            ->assertJsonPath('data.fin_vigente_en', '2026-11-17T10:20:00-04:00')
            ->assertJsonPath('data.horario_ampliado', true)
            ->assertJsonPath('data.minutos_ampliacion', 20)
            ->assertJsonPath('data.plazo_cierre_automatico_en', '2026-11-17T10:30:00-04:00');
        $fresh = $exam->fresh();
        $this->assertSame(60, $fresh->duracion);
        $this->assertSame(20, $fresh->minutos_ampliacion);
        $this->assertTrue($fresh->ampliado_en->equalTo(Carbon::parse('2026-11-17T14:04:00Z')));
        $this->assertNull($fresh->cronometro_iniciado_en);
        $this->assertNull($fresh->cronometro_vence_en);
        $this->assertTrue($fresh->ingreso_ordinario_cerrado_en->equalTo($closedAt));
        $this->assertTrue(app(ExamTimingService::class)->hasEnded($fresh));

        $this->extendExam($exam)->assertStatus(409);
        $log = AuditLog::query()->where('tabla_afectada', 'examen')->sole();
        $this->assertSame('AMPLIAR_HORARIO_EXAMEN', $log->accion->operacion);
        $this->assertSame($this->docenteId, $log->id_usuario);
        $this->assertSame($exam->id_examen, $log->nuevo_valor['id_examen']);
        $this->assertSame($this->docenteId, $log->nuevo_valor['ampliado_por']);
        $this->assertSame('2026-11-17T10:00:00-04:00', $log->antiguo_valor['fin_vigente_antes_en']);
        $this->assertSame('2026-11-17T10:20:00-04:00', $log->nuevo_valor['fin_vigente_en']);
        $this->assertSame('2026-11-17T14:04:00+00:00', $log->nuevo_valor['ampliado_en']);
        $this->assertSame(20, $log->nuevo_valor['minutos_adicionales']);

        $detail = app(AuditLogQueryService::class)->find($log->id_log);
        $changes = collect($detail['cambios'])->keyBy('campo');
        $this->assertSame($this->docenteId, $detail['usuario']['id_usuario']);
        $this->assertSame($exam->id_examen, $detail['registro']['ids']['id_examen']);
        $this->assertSame(20, $changes['minutos_adicionales']['nuevo']);
        $this->assertSame('2026-11-17T10:00:00-04:00', $changes['fin_vigente_antes_en']['anterior']);
        $this->assertSame('Minutos adicionales', $changes['minutos_adicionales']['etiqueta']);
        $this->assertSame('Fin vigente después de la ampliación', $changes['fin_vigente_en']['etiqueta']);
        $this->assertSame($this->docenteId, $changes['ampliado_por']['nuevo']);
        $this->assertSame('2026-11-17T10:20:00-04:00', $changes['fin_vigente_en']['nuevo']);
        $this->assertSame('2026-11-17T14:04:00+00:00', $changes['ampliado_en']['nuevo']);
        $this->assertNotEmpty($detail['fecha_hora']);
    }

    public function test_rechaza_minutos_invalidos_ampliacion_anticipada_y_docente_ajeno(): void
    {
        $exam = $this->runningExam();
        $this->postJson($this->url($exam), ['minutos_adicionales' => 0])
            ->assertJsonValidationErrors(['minutos_adicionales']);

        Carbon::setTestNow(Carbon::parse('2026-11-17T13:59:59Z'));
        $this->extendExam($exam)->assertStatus(409);

        $this->actAsTeacher($this->otroDocenteId);
        $this->extendExam($exam)->assertForbidden();
        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_permite_ampliar_exactamente_al_fin_programado(): void
    {
        $exam = $this->runningExam();
        Carbon::setTestNow(Carbon::parse('2026-11-17T14:00:00Z'));

        $this->extendExam($exam)->assertOk();
    }

    public function test_rechaza_ampliacion_en_el_plazo_o_despues_aunque_el_examen_siga_en_curso(): void
    {
        $exam = $this->runningExam();
        $deadline = Carbon::parse('2026-11-17T14:10:00Z');
        foreach ([$deadline, $deadline->copy()->addSecond()] as $now) {
            Carbon::setTestNow($now);
            $this->extendExam($exam)->assertStatus(409);
        }

        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_rechaza_ampliacion_si_el_plazo_vence_mientras_espera_por_un_ambiente(): void
    {
        $exam = $this->runningExam();
        $this->partialMock(ExamScheduleConflictService::class, function ($mock): void {
            $mock->shouldReceive('assertExtensionRoomsAvailable')->once()->andReturnUsing(function (): void {
                Carbon::setTestNow(Carbon::parse('2026-11-17T14:10:00Z'));
            });
        });

        $this->extendExam($exam)->assertStatus(409);
        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_rechaza_un_ambiente_ajeno_en_el_tramo_adicional(): void
    {
        $exam = $this->runningExam();
        $other = $this->createExam([
            'fecha' => '2026-11-17',
            'hora_inicio' => '10:10',
            'id_usuario_docente' => $this->otroDocenteId,
        ], [$this->aulaId]);

        $this->extendExam($exam)->assertJsonValidationErrors('minutos_adicionales');
        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
        $other->update(['estado' => Exam::CANCELADO]);
        $this->extendExam($exam)->assertOk();
    }

    public function test_revertir_la_migracion_elimina_metadatos_del_examen_y_conserva_la_bitacora(): void
    {
        $exam = $this->runningExam();
        $this->extendExam($exam)->assertOk();
        $before = AuditLog::query()->where('tabla_afectada', 'examen')->sole()->getAttributes();

        $migration = require database_path('migrations/2026_11_28_000004_add_exam_extension_minutes.php');
        $migration->down();

        $this->assertFalse(Schema::hasColumn('examen', 'minutos_ampliacion'));
        $this->assertFalse(Schema::hasColumn('examen', 'ampliado_en'));
        $this->assertSame($this->docenteId, $exam->fresh()->id_usuario_docente);
        $this->assertSame(60, $exam->fresh()->duracion);

        $migration->up();

        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertNull($exam->fresh()->ampliado_en);
        $this->assertSame($before, AuditLog::query()->where('tabla_afectada', 'examen')->sole()->getAttributes());
    }

    public function test_permite_simultaneos_propios_y_ajenos_en_otro_ambiente(): void
    {
        $exam = $this->runningExam();
        $next = ['fecha' => '2026-11-17', 'hora_inicio' => '10:10'];
        $this->createExam($next, [$this->aulaId]);
        $this->createExam($next + ['id_usuario_docente' => $this->otroDocenteId], [$this->otraAulaId]);
        $this->extendExam($exam)->assertOk();
    }

    public function test_una_reserva_posterior_respeta_la_ampliacion_que_cruza_medianoche(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18T03:56:00Z'));
        $exam = $this->createExam([
            'fecha' => '2026-11-17',
            'estado' => Exam::EN_CURSO,
            'hora_inicio' => '22:55',
            'duracion' => 60,
            'id_usuario_docente' => $this->otroDocenteId,
        ], [$this->aulaId]);
        $this->actAsTeacher($this->otroDocenteId);
        $this->extendExam($exam)->assertOk();

        $this->actAsTeacher($this->docenteId);
        $this->postJson('/api/examenes', $this->validPayload([
            'fecha' => '2026-11-18',
            'hora_inicio' => '00:05',
        ]))->assertJsonValidationErrors('ambientes');
    }

    public function test_el_planificador_relee_la_ampliacion_antes_de_cerrar_y_respeta_el_nuevo_plazo(): void
    {
        $exam = $this->runningExam();
        $timing = app(ExamTimingService::class);
        $oldDeadline = Carbon::parse('2026-11-17T14:10:00Z');
        Carbon::setTestNow($oldDeadline);
        $this->partialMock(ExamTimingService::class, function ($mock) use ($timing, $exam, $oldDeadline): void {
            $attempted = false;
            $mock->shouldReceive('finishesAutomaticallyAt')->andReturnUsing(
                function (Exam $candidate) use ($timing, $exam, $oldDeadline, &$attempted): Carbon {
                    if (! $attempted) {
                        $attempted = true;
                        Carbon::withTestNow($oldDeadline->copy()->subSecond(), function () use ($exam): void {
                            $this->extendExam($exam)->assertOk();
                        });
                    }

                    return $timing->finishesAutomaticallyAt($candidate);
                }
            );
        });

        $lifecycle = app(ExamLifecycleService::class);
        $this->assertSame(0, $lifecycle->finishExpired($oldDeadline));
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertSame(0, $lifecycle->finishExpired(Carbon::parse('2026-11-17T14:29:59Z')));
        $this->assertSame(1, $lifecycle->finishExpired(Carbon::parse('2026-11-17T14:30:00Z')));
        $this->assertSame(Exam::FINALIZADO, $exam->fresh()->estado);
        $this->assertTrue($exam->fresh()->fin_automatico);
        $detail = $this->getJson("/api/examenes/{$exam->id_examen}")
            ->assertOk()
            ->assertJsonPath('data.tipo_cierre', 'AUTOMATICO');
        $this->assertTrue(
            Carbon::parse($detail->json('data.fin_real_en'))->equalTo(Carbon::parse('2026-11-17T14:30:00Z'))
        );
    }

    public function test_rechaza_ampliacion_si_el_planificador_ya_confirmo_el_cierre(): void
    {
        $exam = $this->runningExam();
        $now = Carbon::parse('2026-11-17T14:10:00Z');
        Carbon::setTestNow($now);
        $this->assertSame(1, app(ExamLifecycleService::class)->finishExpired($now));
        $this->extendExam($exam)->assertStatus(409);
        $this->assertNull($exam->fresh()->minutos_ampliacion);
    }

    private function runningExam(): Exam
    {
        return $this->createExam([
            'fecha' => '2026-11-17',
            'estado' => Exam::EN_CURSO,
            'hora_inicio' => '09:00',
            'duracion' => 60,
        ], [$this->aulaId]);
    }

    private function extendExam(Exam $exam): TestResponse
    {
        return $this->postJson($this->url($exam), ['minutos_adicionales' => 20]);
    }

    private function url(Exam $exam): string
    {
        return "/api/examenes/{$exam->id_examen}/ampliar-horario";
    }
}
