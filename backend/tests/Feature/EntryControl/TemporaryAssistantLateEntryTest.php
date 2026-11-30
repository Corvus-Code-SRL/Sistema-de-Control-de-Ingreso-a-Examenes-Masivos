<?php

namespace Tests\Feature\EntryControl;

use App\Models\Exam;
use App\Models\IncidentType;
use App\Services\EntryControl\VerificationService;
use Database\Seeders\IncidentTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsLateEntryExam;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067, criterio 6: en «Registrar con retraso» y en «En curso» el auxiliar temporal actúa solo en su examen y su
 * ambiente, y puede reportar un rechazo de ingreso con los tipos de falta; no autoriza ni resuelve solicitudes.
 */
class TemporaryAssistantLateEntryTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsLateEntryExam;
    use SeedsTemporaryAssistants;

    private const WRONG_CI = '0000001';

    private string $temporaryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLateEntryExam();
        $this->seed(IncidentTypeSeeder::class);
        Storage::fake('local');
        Storage::fake('public');

        $this->temporaryId = $this->createTemporaryAssistant((int) $this->exam->id_examen, $this->aulaId)->id_usuario;
        $this->actAsUserId($this->temporaryId);
    }

    private function verify(int $studentId, int $roomId, ?Exam $exam = null): TestResponse
    {
        return $this->postJson($this->lateEntryUrl('verificar', $exam), [
            'cod_sis' => $this->studentColumn($studentId, 'cod_sis'),
            'id_ambiente' => $roomId,
            'ci' => self::WRONG_CI,
        ]);
    }

    private function otherExam(): Exam
    {
        $exam = $this->createExam(
            array_merge(['estado' => Exam::EN_CURSO, 'nombre_examen' => 'Otro examen'], $this->entryOpen(true)),
            [$this->aulaId]
        );
        DB::table('grupo_examen')->insert(['id_examen' => $exam->id_examen, 'id_grupo' => $this->grupoPropioId]);

        return $exam;
    }

    public function test_verifica_con_retraso_en_su_ambiente_y_queda_como_controlador(): void
    {
        $response = $this->verify($this->firstStudentId, $this->aulaId)
            ->assertOk()
            ->assertJsonPath('data.veredicto', VerificationService::CI_MISMATCH);

        $this->assertDatabaseHas('intento_ingreso', [
            'id_intento' => $response->json('data.id_intento'),
            'id_ambiente' => $this->aulaId,
            'id_usuario_controlador' => $this->temporaryId,
        ]);
    }

    public function test_reporta_el_rechazo_con_los_tipos_de_falta(): void
    {
        $this->getJson('/api/tipos-falta')->assertOk()->assertJsonCount(IncidentType::query()->count(), 'data');

        $attemptId = $this->verify($this->firstStudentId, $this->aulaId)->json('data.id_intento');

        $this->post($this->lateEntryUrl("intentos/{$attemptId}/reporte"), [
            'id_tipo_falta' => IncidentType::query()->firstOrFail()->id_falta,
            'descripcion' => 'El carnet no corresponde a la fotografía.',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->getJson(
            "/api/control-ingreso/examenes/{$this->exam->id_examen}/intentos?id_ambiente={$this->aulaId}"
        )->assertOk();
    }

    public function test_no_reporta_un_rechazo_de_otro_ambiente(): void
    {
        $this->actAsTeacher($this->docenteId);
        $attemptId = $this->verify($this->secondStudentId, $this->otraAulaId)->json('data.id_intento');
        $this->actAsUserId($this->temporaryId);

        $this->post($this->lateEntryUrl("intentos/{$attemptId}/reporte"), [
            'id_tipo_falta' => IncidentType::query()->firstOrFail()->id_falta,
            'descripcion' => 'Intento de otro ambiente.',
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_no_verifica_con_retraso_en_otro_ambiente_ni_en_otro_examen(): void
    {
        $this->verify($this->secondStudentId, $this->otraAulaId)->assertForbidden();
        $this->verify($this->firstStudentId, $this->aulaId, $this->otherExam())->assertForbidden();
        $this->getJson($this->lateEntryUrl('solicitudes', $this->otherExam()))->assertForbidden();
    }

    public function test_no_autoriza_ni_rechaza_solicitudes_porque_eso_es_del_docente(): void
    {
        $this->postJson($this->lateEntryUrl('solicitudes/1/autorizar'))->assertForbidden();
        $this->postJson($this->lateEntryUrl('solicitudes/1/rechazar'))->assertForbidden();
    }

    public function test_ve_la_pantalla_en_curso_de_su_examen_y_no_la_de_otro(): void
    {
        $this->getJson("/api/examenes/{$this->exam->id_examen}/en-curso")
            ->assertOk()
            ->assertJsonPath('data.id_examen', (int) $this->exam->id_examen)
            ->assertJsonPath('data.incidencias_habilitadas', false)
            ->assertJsonPath('data.situaciones_habilitadas', false);

        $this->getJson('/api/examenes/' . $this->otherExam()->id_examen . '/en-curso')->assertForbidden();
    }
}
