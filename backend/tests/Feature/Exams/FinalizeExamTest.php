<?php

namespace Tests\Feature\Exams;

use App\Models\Action;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\Role;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\Exams\ExamLifecycleService;
use App\Services\Exams\ExamParticipantService;
use App\Services\Security\AuditLogQueryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/** Finalización manual del examen (HU-047): permisos, estados, auditoría y conservación de datos. */
class FinalizeExamTest extends TestCase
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

    public function test_finalizacion_conserva_estudiantes_esperados_aunque_cambie_la_nomina(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $this->postJson($this->url($exam))
            ->assertOk()
            ->assertJsonPath('data.estado', Exam::FINALIZADO);

        $this->assertSame(2, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->where('estado_ingreso', 'NO_INGRESO')
            ->where('estado_habilitacion', 'HABILITADO')
            ->count());

        $this->enrollStudents($this->grupoPropioId, 5);

        $this->assertSame(7, DB::table('grupo_estudiante')
            ->where('id_grupo', $this->grupoPropioId)
            ->count());

        $counts = app(ExamParticipantService::class)->counts((int) $exam->id_examen);
        $this->assertSame(2, $counts['esperados']);
        $this->assertSame(0, $counts['ingresados']);
        $this->assertSame(2, $counts['pendientes']);

        $this->getJson("/api/examenes/{$exam->id_examen}")
            ->assertOk()
            ->assertJsonPath('data.grupos.0.cantidad_estudiantes', 2);
    }

    public function test_docente_creador_finaliza_en_curso_desactiva_snapshot_y_audita(): void
    {
        $exam = $this->createExam($this->examStateAttributes('INGRESO_ABIERTO'), [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);
        app(RoomAssignmentService::class)->prepare((int) $exam->id_examen);
        $this->assertTrue(app(EntryControlSnapshotService::class)->ready((int) $exam->id_examen));
        $exam->update(['estado' => Exam::EN_CURSO]);

        $finishedAt = Carbon::parse('2026-10-01T15:32:45Z');
        Carbon::setTestNow($finishedAt);
        try {
            $this->postJson($this->url($exam))
                ->assertOk()
                ->assertJsonPath('mensaje', 'Examen finalizado correctamente.')
                ->assertJsonPath('data.estado', Exam::FINALIZADO)
                ->assertJsonPath('data.fin_real_en', $finishedAt->toIso8601String())
                ->assertJsonPath('data.fin_automatico', false);

            $this->postJson($this->url($exam))->assertStatus(409);
        } finally {
            Carbon::setTestNow();
        }

        $closed = $exam->fresh();
        $this->assertSame(Exam::FINALIZADO, $closed->estado);
        $this->assertTrue($closed->fin_real_en->equalTo($finishedAt));
        $this->assertFalse($closed->fin_automatico);
        $this->assertFalse(app(EntryControlSnapshotService::class)->ready((int) $exam->id_examen));

        $log = AuditLog::query()->where('tabla_afectada', 'examen')->orderByDesc('id_log')->firstOrFail();
        $this->assertSame(
            'FINALIZAR',
            Action::query()->whereKey($log->id_accion)->value('operacion')
        );
        $this->assertSame($this->docenteId, $log->id_usuario);
        $this->assertEquals(
            ['id_examen' => $exam->id_examen, 'estado' => Exam::EN_CURSO],
            $log->antiguo_valor
        );
        $this->assertEquals(
            ['id_examen' => $exam->id_examen, 'estado' => Exam::FINALIZADO],
            $log->nuevo_valor
        );
        $detail = app(AuditLogQueryService::class)->find($log->id_log);
        $this->assertFalse($detail['automatico']);
        $this->assertSame('persona', $detail['usuario']['tipo']);
        $this->assertSame($this->docenteId, $detail['usuario']['id_usuario']);
        $this->assertSame(2, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->where('estado_ingreso', 'NO_INGRESO')
            ->count());
    }

    public function test_solo_docente_creador_puede_finalizar(): void
    {
        $exam = $this->createExam([
            'estado' => Exam::EN_CURSO,
            'id_usuario_docente' => $this->otroDocenteId,
        ]);

        $this->postJson($this->url($exam))->assertForbidden();

        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_un_auxiliar_no_puede_finalizar_ni_estando_habilitado_en_el_examen(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        $auxiliaryId = '33333333-3333-4333-8333-000000000099';
        DB::table('usuario')->insert([
            'id_usuario' => $auxiliaryId,
            'nombre' => 'Auxiliar',
            'apellido_paterno' => 'Habilitado',
            'correo' => 'auxiliar.habilitado@test.com',
            'contrasenia' => 'x',
            'cod_sis' => '202400099',
            'estado' => 'ACTIVO',
        ]);
        $roleId = Role::firstOrCreate(
            ['nombre_rol' => Role::AUXILIAR],
            ['descripcion' => 'Auxiliar de docencia', 'estado' => 'ACTIVO']
        )->id_rol;
        DB::table('usuario_rol')->insert([
            'id_usuario' => $auxiliaryId,
            'id_rol' => $roleId,
            'fecha_inicio' => now(),
        ]);
        DB::table('examen_auxiliar')->insert([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $auxiliaryId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $this->aulaId,
        ]);
        $this->actAsUserId($auxiliaryId);

        $this->postJson($this->url($exam))
            ->assertForbidden()
            ->assertJsonPath('message', 'Solo un docente puede finalizar un examen.');
        $this->postJson("/api/examenes/{$exam->id_examen}/ampliar-horario", [
            'minutos_adicionales' => 15,
        ])->assertForbidden();

        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_finalizacion_requiere_autenticacion(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO]);
        $this->actAsGuest();

        $this->postJson($this->url($exam))->assertUnauthorized();
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
    }

    public function test_docente_invitado_vigente_puede_finalizar_su_examen(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO]);
        $guestRoleId = Role::firstOrCreate(
            ['nombre_rol' => Role::INVITADO],
            ['descripcion' => 'Docente invitado', 'estado' => 'ACTIVO']
        )->id_rol;
        DB::table('usuario_rol')->where('id_usuario', $this->docenteId)->whereNull('fecha_fin')
            ->update(['fecha_fin' => now()]);
        DB::table('usuario')->where('id_usuario', $this->docenteId)->update(['cod_sis' => 'INV4821']);
        DB::table('usuario_rol')->insert([
            'id_usuario' => $this->docenteId,
            'id_rol' => $guestRoleId,
            'fecha_inicio' => now(),
        ]);
        $this->actAsUserId($this->docenteId);

        $this->postJson($this->url($exam))->assertOk()->assertJsonPath('data.estado', Exam::FINALIZADO);
    }

    public function test_finalizacion_manual_rechaza_estados_distintos_de_en_curso(): void
    {
        foreach ([Exam::PROGRAMADO, 'INGRESO_ABIERTO', Exam::CANCELADO, Exam::FINALIZADO] as $state) {
            $exam = $this->createExam(array_merge(
                ['nombre_examen' => "Examen {$state}"],
                $this->examStateAttributes($state)
            ));

            $this->postJson($this->url($exam))->assertStatus(409);
            $this->assertSame($exam->estado, $exam->fresh()->estado);
        }
    }

    public function test_fin_manual_conserva_el_instante_real_aunque_el_plazo_sea_posterior(): void
    {
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'hora_fin' => '11:34',
            'duracion' => 90,
            'estado' => Exam::EN_CURSO,
        ]);

        $manualAt = Carbon::parse('2026-10-01T15:10:30Z');
        Carbon::setTestNow($manualAt);
        try {
            $this->getJson("/api/examenes/{$exam->id_examen}")
                ->assertOk()
                ->assertJsonPath('data.horario_ampliado', false)
                ->assertJsonPath('data.fin_efectivo_en', '2026-10-01T11:34:00-04:00')
                ->assertJsonPath('data.fin_vigente_en', null)
                ->assertJsonPath('data.plazo_cierre_automatico_en', '2026-10-01T11:44:00-04:00')
                ->assertJsonPath('data.tipo_cierre', null);
            $this->postJson($this->url($exam))
                ->assertOk()
                ->assertJsonPath('data.tipo_cierre', 'MANUAL');
        } finally {
            Carbon::setTestNow();
        }

        $closed = $exam->fresh();
        $this->assertTrue($closed->fin_real_en->equalTo($manualAt));
        $this->assertFalse($closed->fin_automatico);
        $this->assertNull($closed->cronometro_iniciado_en);
    }

    public function test_cierre_manual_vencido_no_reemplaza_al_cierre_automatico(): void
    {
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '10:04',
            'duracion' => 90,
            'estado' => Exam::EN_CURSO,
        ]);
        $deadline = Carbon::parse('2026-10-01 11:44:00', config('sciem.zona_horaria'));
        foreach ([$deadline, $deadline->copy()->addSecond()] as $now) {
            Carbon::withTestNow($now, function () use ($exam): void {
                $this->postJson($this->url($exam))->assertStatus(409);
            });
        }

        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->assertNull($exam->fresh()->fin_real_en);
        $this->assertSame(0, AuditLog::query()->where('tabla_afectada', 'examen')->count());

        $lifecycle = app(ExamLifecycleService::class);
        $this->assertSame(1, $lifecycle->finishExpired($deadline->copy()->addMinute()));
        $this->assertSame(0, $lifecycle->finishExpired($deadline->copy()->addMinutes(2)));
        $closed = $exam->fresh();
        $this->assertTrue($closed->fin_automatico);
        $this->assertTrue($closed->fin_real_en->equalTo($deadline));
    }

    public function test_cierre_manual_con_ampliacion_respeta_el_nuevo_plazo(): void
    {
        $exam = $this->createExam([
            'fecha' => '2026-10-01',
            'hora_inicio' => '14:30',
            'duracion' => 60,
            'estado' => Exam::EN_CURSO,
        ]);

        Carbon::withTestNow(Carbon::parse('2026-10-01T19:35:00Z'), function () use ($exam): void {
            $this->postJson("/api/examenes/{$exam->id_examen}/ampliar-horario", [
                'minutos_adicionales' => 15,
            ])->assertOk()->assertJsonPath('data.plazo_cierre_automatico_en', '2026-10-01T15:55:00-04:00');
        });
        Carbon::withTestNow(Carbon::parse('2026-10-01T19:54:59Z'), function () use ($exam): void {
            $this->postJson($this->url($exam))->assertOk()->assertJsonPath('data.tipo_cierre', 'MANUAL');
        });
    }

    public function test_finalizacion_conserva_ingresos_existentes(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $students = DB::table('grupo_estudiante')
            ->where('id_grupo', $this->grupoPropioId)
            ->orderBy('id_estudiante')
            ->pluck('id_estudiante');

        DB::table('examen_estudiante')->insert([
            [
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $students[0],
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => 'HABILITADO',
                'estado_ingreso' => 'INGRESO',
                'hora_ingreso' => '08:05:00',
            ],
            [
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $students[1],
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => 'HABILITADO',
                'estado_ingreso' => 'CON_RETRASO',
                'hora_ingreso' => '08:30:00',
            ],
        ]);

         $response = $this->postJson($this->url($exam));

         $response->assertOk()
         ->assertJsonPath('data.estado', Exam::FINALIZADO);

        $this->assertArrayNotHasKey('estadisticas', $response->json('data'));

        $this->assertSame(2, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->count());
        $this->assertSame(1, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->where('estado_ingreso', 'INGRESO')
            ->count());
        $this->assertSame(1, DB::table('examen_estudiante')
            ->where('id_examen', $exam->id_examen)
            ->where('estado_ingreso', 'CON_RETRASO')
            ->count());

        $counts = app(ExamParticipantService::class)->counts((int) $exam->id_examen);
        $this->assertSame(2, $counts['esperados']);
        $this->assertSame(2, $counts['ingresados']);
        $this->assertSame(0, $counts['pendientes']);
    }

    public function test_finalizar_examen_inexistente_responde_404(): void
    {
        $this->postJson('/api/examenes/999999/finalizar')->assertNotFound();
    }
}
