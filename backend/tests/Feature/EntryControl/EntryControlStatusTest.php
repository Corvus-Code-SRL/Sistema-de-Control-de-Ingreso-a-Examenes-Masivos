<?php

namespace Tests\Feature\EntryControl;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\User;
use App\Services\EntryControl\CloseOrdinaryEntryService;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\Exams\ExamLifecycleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

class EntryControlStatusTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    public function test_contexto_usa_la_cuota_de_sondeo(): void
    {
        $middleware = Route::getRoutes()->getByName('control-ingreso.examenes.contexto')->gatherMiddleware();

        $this->assertContains('throttle:polling', $middleware);
        $this->assertNotContains('throttle:api', $middleware);
    }

    public function test_estado_del_examen_devuelve_nomina_y_latido(): void
    {
        $this->seedExamCatalog();
        $exam = $this->createExam([], [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);
        app(RoomAssignmentService::class)->prepare($exam->id_examen);

        $this->actingAs(User::query()->findOrFail($this->docenteId))
            ->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/estado")
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.ingresados', 0)
            ->assertJsonPath('data.pendientes', 2)
            ->assertJsonStructure(['data' => ['conectados', 'version', 'ultimos_ingresos']]);
    }

    public function test_lista_incluye_progreso_y_apertura_programada_del_examen(): void
    {
        $this->seedExamCatalog();
        $exam = $this->createExam($this->examStateAttributes('INGRESO_ABIERTO'), [$this->aulaId]);
        DB::table('examen')->where('id_examen', $exam->id_examen)->update(['minutos_apertura' => 20]);
        $exam->refresh();
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);
        $studentId = DB::table('grupo_estudiante')
            ->where('id_grupo', $this->grupoPropioId)
            ->value('id_estudiante');
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_grupo' => $this->grupoPropioId,
            'estado_habilitacion' => 'HABILITADO',
            'estado_ingreso' => 'INGRESO',
            'hora_ingreso' => '08:00:00',
        ]);

        $openingAt = app(\App\Services\Exams\ExamTimingService::class)
            ->startsAt($exam)->subMinutes(20)->toIso8601String();

        $this->actingAs(User::query()->findOrFail($this->docenteId))
            ->getJson('/api/control-ingreso/examenes')
            ->assertOk()
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.apertura_programada_en', $openingAt)
            ->assertJsonPath('data.0.total', 2)
            ->assertJsonPath('data.0.ingresados', 1)
            ->assertJsonPath('data.0.pendientes', 1)
            ->assertJsonPath('data.0.motivo_apertura', null)
            ->assertJsonPath('data.0.rol_controlador', 'DOCENTE');
    }

    public function test_el_creador_ve_su_examen_programado_sin_poder_verificar_aun(): void
    {
        $this->seedExamCatalog();
        $exam = $this->createExam([], [$this->aulaId]);

        $this->actingAs(User::query()->findOrFail($this->docenteId))
            ->getJson('/api/control-ingreso/examenes')
            ->assertOk()
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.estado', Exam::PROGRAMADO);

        $this->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/contexto")
            ->assertOk()
            ->assertJsonPath('data.rol_controlador', 'DOCENTE')
            ->assertJsonPath('data.estado', Exam::PROGRAMADO);

        $this->postJson("/api/control-ingreso/examenes/{$exam->id_examen}/verificar", [
            'cod_sis' => '202300001',
            'ci_hmac' => $this->ciHash('1234567'),
            'id_ambiente' => $this->aulaId,
        ])->assertStatus(409);

        $this->actingAs(User::query()->findOrFail($this->otroDocenteId))
            ->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/contexto")
            ->assertForbidden();
    }

    public function test_examen_cuya_duracion_termino_no_aparece_ni_admite_contexto(): void
    {
        $timezone = config('sciem.zona_horaria');
        Carbon::setTestNow(Carbon::parse('2026-10-01 12:00:00', $timezone));
        try {
            $this->seedExamCatalog();
            $exam = $this->createExam(array_merge([
                'fecha' => '2026-10-01',
                'hora_inicio' => '10:00',
                'hora_fin' => '11:00',
                'duracion' => 60,
            ], $this->examStateAttributes('INGRESO_ABIERTO')), [$this->aulaId]);

            $this->actingAs(User::query()->findOrFail($this->docenteId))
                ->getJson('/api/control-ingreso/examenes')
                ->assertOk()
                ->assertJsonMissing(['id_examen' => $exam->id_examen]);

            $this->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/contexto")
                ->assertStatus(409)
                ->assertJsonPath('message', 'El tiempo de control de ingreso del examen ya terminó.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_lista_contexto_y_aula_fija_del_auxiliar(): void
    {
        $this->seedExamCatalog();
        $exam = $this->createExam($this->examStateAttributes('INGRESO_ABIERTO'), [$this->aulaId, $this->otraAulaId]);
        DB::table('examen_auxiliar')->insert([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->otroDocenteId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $this->aulaId,
        ]);

        $this->actingAs(User::query()->findOrFail($this->otroDocenteId))
            ->getJson('/api/control-ingreso/examenes')
            ->assertOk()
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.rol_controlador', 'AUXILIAR')
            ->assertJsonPath('data.0.id_ambiente_asignado', $this->aulaId)
            ->assertJsonPath('data.0.ambiente_asignado', '691A');

        $this->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/contexto")
            ->assertOk()
            ->assertJsonPath('data.rol_controlador', 'AUXILIAR')
            ->assertJsonPath('data.id_ambiente_asignado', $this->aulaId);

        $this->actingAs(User::query()->findOrFail($this->docenteId))
            ->getJson("/api/control-ingreso/examenes/{$exam->id_examen}/contexto")
            ->assertOk()
            ->assertJsonPath('data.rol_controlador', 'DOCENTE')
            ->assertJsonPath('data.id_ambiente_asignado', null)
            ->assertJsonCount(2, 'data.ambientes');
    }

    public function test_el_inicio_programado_mantiene_el_control_hasta_el_cierre_ordinario(): void
    {
        $this->seedExamCatalog();

        $exam = $this->createExam([], [$this->aulaId])->fresh();

        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        app(RoomAssignmentService::class)->prepare($exam->id_examen);

        $url = "/api/control-ingreso/examenes/{$exam->id_examen}/estado";

        $this->actingAs(User::query()->findOrFail($this->docenteId))
            ->getJson($url)
            ->assertOk();

        $timing = app(\App\Services\Exams\ExamTimingService::class);
        app(ExamLifecycleService::class)->startExpired($timing->opensAt($exam));
        $this->assertSame(Exam::PROGRAMADO, $exam->fresh()->estado);
        $this->getJson($url)->assertOk();

        app(ExamLifecycleService::class)->startExpired($timing->startsAt($exam));
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
        $this->getJson($url)->assertOk();

        $this->postJson("/api/control-ingreso/examenes/{$exam->id_examen}/cerrar-ingreso-ordinario")
            ->assertOk();
        $this->assertNotNull($exam->fresh()->ingreso_ordinario_cerrado_en);
        $this->assertTrue(CloseOrdinaryEntryService::isClosed((int) $exam->id_examen));
        AuditLog::query()->where('tabla_afectada', 'examen')->delete();
        $this->assertTrue(CloseOrdinaryEntryService::isClosed((int) $exam->id_examen));
        $this->getJson($url)->assertStatus(409);
    }
    public function test_el_cierre_despues_de_la_apertura_anticipada_habilita_retrasos_y_no_reabre_el_control(): void
    {
        $this->seedExamCatalog();
        $exam = $this->createExam([], [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);

        $startsAt = app(\App\Services\Exams\ExamTimingService::class)->startsAt($exam);
        Carbon::setTestNow($startsAt->copy()->subMinutes(5));
        try {
            app(RoomAssignmentService::class)->prepare((int) $exam->id_examen);
            $this->assertTrue(app(\App\Services\Exams\ExamRosterLockService::class)->isLocked($this->grupoPropioId));
            $this->actingAs(User::query()->findOrFail($this->docenteId));
            $closeUrl = "/api/control-ingreso/examenes/{$exam->id_examen}/cerrar-ingreso-ordinario";
            $lateUrl = "/api/control-ingreso/examenes/{$exam->id_examen}/retrasos/solicitudes";

            // El ingreso ordinario solo se cierra con el examen en curso.
            $this->postJson($closeUrl)->assertStatus(409)
                ->assertJsonPath('message', 'El ingreso ordinario solo se puede cerrar cuando el examen está en curso.');
            $this->assertNull($exam->fresh()->ingreso_ordinario_cerrado_en);

            app(ExamLifecycleService::class)->startExpired($startsAt->copy()->subMinutes(5));
            $this->assertSame(Exam::PROGRAMADO, $exam->fresh()->estado);
            app(ExamLifecycleService::class)->startExpired($startsAt);
            $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
            $this->assertNull($exam->fresh()->ingreso_ordinario_cerrado_en);
            $this->getJson("/api/examenes/{$exam->id_examen}/en-curso")->assertOk();
            $this->getJson($lateUrl)->assertStatus(409)
                ->assertJsonPath('message', 'El ingreso ordinario sigue abierto. Registre el ingreso desde Control de ingreso.');

            $this->postJson($closeUrl)->assertOk();
            $this->assertNotNull($exam->fresh()->ingreso_ordinario_cerrado_en);
            $this->getJson($lateUrl)->assertOk();

            app()->call([app(\App\Jobs\OpenEntryControlJob::class), 'handle']);
            $this->assertFalse(app(RoomAssignmentService::class)->hasPreparedSnapshot((int) $exam->id_examen));
        } finally {
            Carbon::setTestNow();
        }
    }

}
