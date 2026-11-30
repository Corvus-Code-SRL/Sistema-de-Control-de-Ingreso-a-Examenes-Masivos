<?php

namespace Tests\Feature\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamInvitation;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-047: capacidades propias de la ampliación y de los horarios, opciones de ampliación que salen de la
 * configuración y sondeo liviano del docente.
 */
class ExamScheduleAccessTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private const SLOT = ['fecha' => '2026-11-17', 'hora_inicio' => '09:00', 'duracion' => 60];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTemporaryAssistants();
        Carbon::setTestNow(Carbon::parse('2026-11-17T14:04:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_acepta_solo_los_minutos_de_la_configuracion(): void
    {
        foreach ([10, 15, 20, 30] as $minutes) {
            $exam = $this->runningExam();
            $this->extend($exam, $minutes)->assertOk()->assertJsonPath('data.minutos_ampliacion', $minutes);
        }

        $exam = $this->runningExam();
        foreach ([0, -10, 5, 25, 31, 1439, 'abc', null] as $invalid) {
            $this->extend($exam, $invalid)->assertJsonValidationErrors('minutos_adicionales');
        }
        $this->assertNull($exam->fresh()->minutos_ampliacion);
        $this->assertSame(4, AuditLog::query()->where('tabla_afectada', 'examen')->count());
    }

    public function test_una_lista_configurada_distinta_cambia_lo_que_acepta_y_lo_que_expone(): void
    {
        config(['sciem.examen_horario.opciones_ampliacion_min' => [5, 45]]);
        $exam = $this->runningExam();

        $this->extend($exam, 20)->assertJsonValidationErrors('minutos_adicionales');
        $this->getJson('/api/examenes/horarios')->assertOk()
            ->assertJsonPath('data.0.opciones_ampliacion', [5, 45]);
        $this->extend($exam, 45)->assertOk()->assertJsonPath('data.opciones_ampliacion', []);
    }

    public function test_solo_expone_opciones_mientras_el_examen_en_curso_puede_ampliarse(): void
    {
        $running = $this->runningExam();
        $scheduled = $this->createExam(self::SLOT + ['estado' => Exam::PROGRAMADO], [$this->otraAulaId]);

        $rows = collect($this->getJson('/api/examenes/horarios')->assertOk()->json('data'))->keyBy('id_examen');

        $this->assertSame([10, 15, 20, 30], $rows[$running->id_examen]['opciones_ampliacion']);
        $this->assertSame([], $rows[$scheduled->id_examen]['opciones_ampliacion']);
    }

    public function test_el_plazo_de_cierre_sale_de_la_configuracion(): void
    {
        config(['sciem.examen_horario.margen_cierre_automatico_min' => 25]);
        $this->runningExam();

        $this->getJson('/api/examenes/horarios')->assertOk()
            ->assertJsonPath('data.0.plazo_cierre_automatico_en', '2026-11-17T10:25:00-04:00');
    }

    public function test_un_auxiliar_no_puede_ampliar_ni_consultar_los_horarios_del_docente(): void
    {
        $exam = $this->runningExam();
        $this->giveRoleTo($this->mariaId, Role::AUXILIAR);
        $this->actAsUserId($this->mariaId);

        $this->extend($exam, 20)->assertForbidden();
        $this->getJson('/api/examenes/horarios')->assertForbidden();
        $this->assertNull($exam->fresh()->minutos_ampliacion);
    }

    public function test_el_sondeo_exige_sesion(): void
    {
        $this->actAsGuest();

        $this->getJson('/api/examenes/horarios')->assertUnauthorized();
    }

    public function test_el_sondeo_liviano_devuelve_solo_los_horarios_de_los_examenes_abiertos_del_docente(): void
    {
        $running = $this->runningExam();
        DB::table('grupo_examen')->insert(['id_examen' => $running->id_examen, 'id_grupo' => $this->grupoPropioId]);
        $scheduled = $this->createExam(self::SLOT + ['estado' => Exam::PROGRAMADO], [$this->otraAulaId]);
        $this->createExam(self::SLOT + ['estado' => Exam::CANCELADO], [$this->aulaId]);
        $this->createExam(self::SLOT + ['id_usuario_docente' => $this->otroDocenteId], [$this->otraAulaId]);
        $recent = $this->finishedExam(Carbon::now('UTC')->subHours(2));
        $this->finishedExam(Carbon::now('UTC')->subHours(30));

        $response = $this->getJson('/api/examenes/horarios')->assertOk();

        $this->assertEqualsCanonicalizing(
            [$running->id_examen, $scheduled->id_examen, $recent->id_examen],
            array_column($response->json('data'), 'id_examen')
        );
        $row = collect($response->json('data'))->firstWhere('id_examen', $running->id_examen);
        $this->assertTrue($row['es_creador']);
        $this->assertSame('2026-11-17T10:00:00-04:00', $row['fin_programado_en']);
        $this->assertSame(['id_grupo', 'num_grupo'], array_keys($row['grupos'][0]));
        $this->assertArrayNotHasKey('ambientes', $row);
        $this->assertArrayNotHasKey('normas', $row);
    }

    public function test_la_ventana_de_finalizados_recientes_sale_de_la_configuracion(): void
    {
        $this->finishedExam(Carbon::now('UTC')->subHours(30));
        $this->getJson('/api/examenes/horarios')->assertOk()->assertJsonCount(0, 'data');

        config(['sciem.examen_horario.reciente_finalizado_horas' => 48]);

        $this->getJson('/api/examenes/horarios')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.estado', Exam::FINALIZADO);
    }

    public function test_un_colaborador_ve_el_horario_sin_ser_creador(): void
    {
        $exam = $this->runningExam();
        ExamInvitation::create([
            'id_examen' => $exam->id_examen,
            'id_docente_creador' => $this->docenteId,
            'id_docente_invitado' => $this->otroDocenteId,
            'fecha_invitacion' => '2026-11-01 10:00:00-04',
            'fecha_respuesta' => '2026-11-02 10:00:00-04',
            'estado' => ExamInvitation::ACEPTADA,
            'permite_agregar_grupos' => true,
        ]);
        $this->actAsTeacher($this->otroDocenteId);

        $this->getJson('/api/examenes/horarios')->assertOk()
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.es_creador', false);
    }

    public function test_un_auxiliar_temporal_ve_solo_el_horario_de_su_examen(): void
    {
        $own = $this->runningExam();
        $this->createExam(self::SLOT + ['estado' => Exam::EN_CURSO], [$this->otraAulaId]);
        $temporary = $this->createTemporaryAssistant($own->id_examen, $this->aulaId);
        $this->actAsUserId($temporary->id_usuario);

        $this->getJson('/api/auxiliar/examenes/horario')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', $own->id_examen);
        $this->getJson('/api/examenes/horarios')->assertForbidden();
    }

    private function runningExam(): Exam
    {
        return $this->createExam(self::SLOT + ['estado' => Exam::EN_CURSO], [$this->aulaId]);
    }

    private function finishedExam(Carbon $finishedAt): Exam
    {
        $exam = $this->createExam(self::SLOT, [$this->aulaId]);
        $exam->forceFill([
            'estado' => Exam::FINALIZADO,
            'fin_real_en' => $finishedAt,
            'fin_automatico' => false,
        ])->save();

        return $exam;
    }

    /** @param  int|string|null  $minutes  Sin tipo fijo para poder probar valores inválidos. */
    private function extend(Exam $exam, $minutes): TestResponse
    {
        return $this->postJson("/api/examenes/{$exam->id_examen}/ampliar-horario", [
            'minutos_adicionales' => $minutes,
        ]);
    }

    private function giveRoleTo(string $userId, string $roleName): void
    {
        DB::table('usuario_rol')->insert([
            'id_usuario' => $userId,
            'id_rol' => Role::where('nombre_rol', $roleName)->value('id_rol'),
            'fecha_inicio' => '2026-01-10 08:00:00',
        ]);
    }
}
