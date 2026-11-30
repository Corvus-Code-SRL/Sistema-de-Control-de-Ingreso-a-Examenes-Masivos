<?php

namespace Tests\Feature\Exams;

use App\Jobs\FinalizeExpiredExamsJob;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Services\Exams\ExamHistoryService;
use App\Services\Exams\ExamLifecycleService;
use App\Services\Exams\ExamTimingService;
use App\Services\Exams\FinalReportService;
use App\Services\Security\AuditLogQueryService;
use App\Services\Security\AuditLogService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/** Cierre automático de exámenes vencidos (HU-047): job, plazos, recuperación y auditoría. */
class FinalizeExamAutomaticTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();
    }

    private function url(Exam $exam): string
    {
        return "/api/examenes/{$exam->id_examen}/finalizar";
    }

    public function test_job_finaliza_en_curso_exactamente_diez_minutos_despues_del_fin(): void
    {
        $timezone = config('sciem.zona_horaria');
        $deadline = Carbon::parse('2026-10-01 11:44:00', $timezone);
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'hora_fin' => '11:34',
            'duracion' => 90,
            'estado' => Exam::EN_CURSO,
        ]);

        $service = app(ExamLifecycleService::class);
        $this->assertSame(0, $service->finishExpired($deadline->copy()->subMinutes(10)));
        $this->assertSame(0, $service->finishExpired($deadline->copy()->subSecond()));
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertNull($exam->fresh()->fin_real_en);

        Carbon::setTestNow($deadline);
        try {
            app(FinalizeExpiredExamsJob::class)->handle($service);
        } finally {
            Carbon::setTestNow();
        }

        $this->postJson($this->url($exam))->assertStatus(409);
        $this->assertSame(0, $service->finishExpired($deadline->copy()->addMinute()));
        $closed = $exam->fresh();
        $this->assertSame(Exam::FINALIZADO, $closed->estado);
        $this->assertTrue($closed->fin_real_en->equalTo($deadline));
        $this->assertTrue($closed->fin_automatico);
        $this->assertSame(1, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_job_no_sobrescribe_un_cierre_manual_entre_la_seleccion_y_el_bloqueo(): void
    {
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'duracion' => 90,
            'estado' => Exam::EN_CURSO,
        ]);
        $deadline = Carbon::parse('2026-10-01 11:44:00', config('sciem.zona_horaria'));
        $this->partialMock(ExamTimingService::class, function ($mock) use ($exam, $deadline): void {
            $mock->shouldReceive('finishesAutomaticallyAt')->twice()->andReturnUsing(
                function () use ($exam, $deadline): Carbon {
                    Carbon::withTestNow($deadline->copy()->subSecond(), function () use ($exam): void {
                        $this->postJson($this->url($exam))->assertOk();
                    });

                    return $deadline;
                },
                fn (): Carbon => $deadline->copy()
            );
        });

        $this->assertSame(0, app(ExamLifecycleService::class)->finishExpired($deadline));
        $this->assertSame(Exam::FINALIZADO, $exam->fresh()->estado);
        $this->assertFalse($exam->fresh()->fin_automatico);
        $this->assertSame(1, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_job_corrige_programados_antiguos_y_finaliza_en_curso(): void
    {
        $attributes = [
            'fecha' => '2026-09-30',
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
            'duracion' => 60,
        ];
        $programmed = $this->createExam($attributes + [
            'nombre_examen' => 'Programado antiguo',
            'estado' => Exam::PROGRAMADO,
        ]);
        $running = $this->createExam($attributes + [
            'nombre_examen' => 'En curso antiguo',
            'estado' => Exam::EN_CURSO,
        ]);
        $entry = $this->createExam($attributes + [
            'nombre_examen' => 'Ingreso abierto antiguo',
            'estado' => Exam::PROGRAMADO,
            'ingreso_abierto_en' => '2026-09-30 11:50:00+00',
        ]);

        $service = app(ExamLifecycleService::class);
        $timezone = config('sciem.zona_horaria');
        $this->assertSame(1, $service->finishExpired(Carbon::parse('2026-09-30 10:59:59', $timezone)));
        $this->assertSame(Exam::PROGRAMADO, $programmed->fresh()->estado);
        $this->assertSame(Exam::PROGRAMADO, $entry->fresh()->estado);

        $this->assertSame(2, $service->finishExpired(Carbon::parse('2026-10-01 12:00:00', $timezone)));
        $this->assertSame(Exam::FINALIZADO, $programmed->fresh()->estado);
        $this->assertSame(Exam::FINALIZADO, $running->fresh()->estado);
        $this->assertSame(Exam::FINALIZADO, $entry->fresh()->estado);
        $this->assertNull($programmed->fresh()->ingreso_abierto_en);
        $this->assertNull($programmed->fresh()->ingreso_ordinario_cerrado_en);
        // El ingreso que seguía abierto se cierra al terminar el examen.
        $this->assertTrue($entry->fresh()->ingreso_ordinario_cerrado_en->equalTo($entry->fresh()->fin_real_en));
    }

    public function test_finalizacion_automatica_congela_esperados_y_audita(): void
    {
        $exam = $this->createExam([
            'fecha' => '2026-09-30',
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
            'duracion' => 60,
            'estado' => Exam::EN_CURSO,
        ]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $finished = app(ExamLifecycleService::class)->finishExpired(
            Carbon::parse('2026-10-01 12:00:00', config('sciem.zona_horaria'))
        );

        $this->assertSame(1, $finished);
        $this->assertSame(Exam::FINALIZADO, $exam->fresh()->estado);
        $this->assertSame(2, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->where('estado_ingreso', 'NO_INGRESO')
            ->count());

        $log = AuditLog::query()
            ->where('tabla_afectada', 'examen')
            ->where('nuevo_valor->id_examen', $exam->id_examen)
            ->sole();

        $this->assertSame('FINALIZAR', $log->accion->operacion);
        $this->assertSame('AUTOMATICA', $log->nuevo_valor['tipo_finalizacion']);
        $this->assertTrue(
            Carbon::parse($log->nuevo_valor['fin_real_en'])->equalTo($exam->fresh()->fin_real_en)
        );
        $this->assertArrayNotHasKey('estudiantes_esperados', $log->nuevo_valor);
        $detail = app(AuditLogQueryService::class)->find($log->id_log);
        $this->assertTrue($detail['automatico']);
        $this->assertSame('automatico', $detail['usuario']['tipo']);
        $this->assertSame($this->docenteId, $detail['usuario']['id_usuario']);
        $this->assertSame($log->usuario->cod_sis, $detail['docente_examen']['cod_sis']);
    }

    public function test_cierre_automatico_tardio_conserva_fin_programado_mas_diez_minutos(): void
    {
        $zone = config('sciem.zona_horaria');
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'hora_fin' => '11:34',
            'duracion' => 90,
            'estado' => Exam::EN_CURSO,
        ]);
        DB::table('examen')->where('id_examen', $exam->id_examen)
            ->update(['ingreso_abierto_en' => '2026-10-01 13:50:00+00']);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        // El planificador corre más de tres horas tarde.
        $late = Carbon::parse('2026-10-01 14:50:00', $zone);
        $this->assertSame(1, app(ExamLifecycleService::class)->finishExpired($late));

        $closed = $exam->fresh();
        $this->assertSame('2026-10-01T15:44:00+00:00', $closed->fin_real_en->utc()->toIso8601String());
        $this->assertTrue($closed->fin_automatico);

        $history = app(ExamHistoryService::class)->show($closed, $this->docenteId);
        $end = collect($history['linea_tiempo'])->firstWhere('tipo', 'fin');
        $this->assertSame('2026-10-01 11:44:00', $end['fecha_hora']);
        $this->assertSame('Automático', $end['detalle']);
        $this->assertTrue($history['fin_automatico']);
        $this->assertSame('2026-10-01T15:44:00+00:00', Carbon::parse($history['fin_real_en'])->utc()->toIso8601String());

        $header = app(FinalReportService::class)->build($closed, $this->docenteId)['cabecera'];
        $this->assertSame('10:04', $header['hora_inicio']);
        $this->assertSame('09:50', $header['hora_apertura']);
        $this->assertSame('11:44', $header['hora_fin']);
        $this->assertSame('2026-10-01T15:44:00+00:00', $closed->ingreso_ordinario_cerrado_en->utc()->toIso8601String());
    }

    public function test_cierre_de_recuperacion_tardio_usa_el_plazo_de_un_examen_que_nunca_paso_a_en_curso(): void
    {
        $zone = config('sciem.zona_horaria');
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'hora_fin' => '11:34',
            'duracion' => 90,
            'estado' => Exam::PROGRAMADO,
            'ingreso_abierto_en' => '2026-10-01 13:50:00+00',
        ]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $this->assertSame(1, app(ExamLifecycleService::class)->finishExpired(
            Carbon::parse('2026-10-01 18:00:00', $zone)
        ));

        $closed = $exam->fresh();
        $this->assertNull($closed->inicio_real_en);
        $this->assertSame('2026-10-01T17:34:00+00:00', $closed->fin_real_en->utc()->toIso8601String());
        $this->assertTrue($closed->fin_automatico);

        $history = app(ExamHistoryService::class)->show($closed, $this->docenteId);
        $timeline = collect($history['linea_tiempo']);
        $start = $timeline->firstWhere('tipo', 'inicio');
        $end = $timeline->firstWhere('tipo', 'fin');
        $this->assertSame('Inicio programado del examen', $start['descripcion']);
        $this->assertSame('Horario previsto', $start['detalle']);
        $this->assertSame('2026-10-01 13:34:00', $end['fecha_hora']);
        $this->assertSame('Automático', $end['detalle']);
        $this->assertTrue($history['fin_automatico']);

        $header = app(FinalReportService::class)->build($closed, $this->docenteId)['cabecera'];
        $this->assertSame('10:04', $header['hora_inicio']);
        $this->assertSame('13:34', $header['hora_fin']);
    }

    public function test_finalizacion_automatica_continua_si_un_examen_falla_al_auditar(): void
    {
        $attributes = [
            'fecha' => '2026-09-30',
            'hora_inicio' => '08:00',
            'hora_fin' => '09:00',
            'duracion' => 60,
            'estado' => Exam::EN_CURSO,
        ];

        $failedExam = $this->createExam($attributes + [
            'nombre_examen' => 'Examen con error',
        ]);
        $successfulExam = $this->createExam($attributes + [
            'nombre_examen' => 'Examen siguiente',
        ]);

        $attempts = 0;
        $this->mock(AuditLogService::class, function ($mock) use (&$attempts): void {
            $mock->shouldReceive('registrar')
                ->twice()
                ->andReturnUsing(function () use (&$attempts): void {
                    $attempts++;
                    if ($attempts === 1) {
                        throw new \RuntimeException('Fallo simulado de auditoria');
                    }
                });
        });

        $finished = app(ExamLifecycleService::class)->finishExpired(
            Carbon::parse('2026-10-01 12:00:00', config('sciem.zona_horaria'))
        );

        $this->assertSame(2, $attempts);
        $this->assertSame(1, $finished);
        $this->assertSame(Exam::EN_CURSO, $failedExam->fresh()->estado);
        $this->assertSame(Exam::FINALIZADO, $successfulExam->fresh()->estado);
    }
}
