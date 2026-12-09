<?php

namespace Tests\Feature\EntryControl;

use App\Models\Exam;
use App\Models\Student;
use App\Models\User;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\Security\TemporaryAssistantLifetime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067, criterio 6: un auxiliar temporal controla el ingreso solo de su examen y de su ambiente, y no ve ninguna
 * otra función del sistema.
 */
class TemporaryAssistantEntryAccessTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->student = Student::query()
            ->join('grupo_estudiante as gs', 'gs.id_estudiante', '=', 'estudiante.id_estudiante')
            ->where('gs.id_grupo', $this->grupoPropioId)
            ->orderBy('estudiante.id_estudiante')
            ->select('estudiante.*')
            ->firstOrFail();
    }

    /** @param array<int, int> $roomIds */
    private function examWithRooms(array $roomIds, string $name = 'Examen'): Exam
    {
        $exam = $this->createExam(['nombre_examen' => $name], $roomIds);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);
        app(RoomAssignmentService::class)->prepare((int) $exam->id_examen);

        return $exam;
    }

    private function temporaryIn(Exam $exam, ?int $roomId): string
    {
        $user = $this->createTemporaryAssistant((int) $exam->id_examen, $roomId);
        app(RoomAssignmentService::class)->prepare((int) $exam->id_examen);
        $this->actAsUserId($user->id_usuario);

        return $user->id_usuario;
    }

    private function url(Exam $exam, string $action): string
    {
        return "/api/control-ingreso/examenes/{$exam->id_examen}/{$action}";
    }

    /** @return array<string, int|string> */
    private function verifyInput(int $roomId): array
    {
        return ['cod_sis' => $this->student->cod_sis, 'id_ambiente' => $roomId];
    }

    public function test_verifica_confirma_y_rechaza_en_su_examen_y_su_ambiente(): void
    {
        $exam = $this->examWithRooms([$this->aulaId]);
        $userId = $this->temporaryIn($exam, $this->aulaId);

        $this->getJson($this->url($exam, 'contexto'))
            ->assertOk()
            ->assertJsonPath('data.rol_controlador', 'AUXILIAR')
            ->assertJsonPath('data.id_ambiente_asignado', $this->aulaId);
        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->aulaId))
            ->assertOk()
            ->assertJsonPath('data.veredicto', 'AUTORIZADO');
        $this->postJson($this->url($exam, 'confirmar-ingreso'), [
            'id_estudiante' => $this->student->id_estudiante,
            'id_ambiente' => $this->aulaId,
        ])->assertCreated();

        $this->assertDatabaseHas('examen_estudiante', [
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $this->student->id_estudiante,
            'id_usuario_controlador' => $userId,
        ]);
    }

    /** Habilita por la API con el control ya abierto, sin volver a preparar la foto de Redis. */
    private function enableAfterOpening(Exam $exam, int $roomId): string
    {
        $this->actAsTeacher($this->docenteId);
        $this->postJson("/api/examenes/{$exam->id_examen}/auxiliares-temporales", [
            'nombre' => 'Rosa', 'apellidos' => 'Mamani', 'ci' => '8123456', 'id_ambiente' => $roomId,
        ])->assertCreated();

        return DB::table('auxiliar_temporal')->where('id_examen', $exam->id_examen)->value('id_usuario');
    }

    public function test_habilitado_con_el_control_abierto_controla_solo_su_ambiente(): void
    {
        $exam = $this->examWithRooms([$this->aulaId, $this->otraAulaId], 'Propio');
        $other = $this->examWithRooms([$this->aulaId], 'Ajeno');
        $userId = $this->enableAfterOpening($exam, $this->aulaId);
        $this->actAsUserId($userId);

        $this->getJson($this->url($exam, 'contexto'))->assertOk()
            ->assertJsonPath('data.id_ambiente_asignado', $this->aulaId);
        $this->getJson($this->url($exam, 'estado'))->assertOk();
        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->aulaId))->assertOk();
        $this->postJson($this->url($exam, 'confirmar-ingreso'), [
            'id_estudiante' => $this->student->id_estudiante,
            'id_ambiente' => $this->aulaId,
        ])->assertCreated();
        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->otraAulaId))->assertForbidden();
        $this->getJson($this->url($other, 'contexto'))->assertForbidden();
    }

    public function test_desactivado_con_el_control_abierto_sale_de_la_foto(): void
    {
        $exam = $this->examWithRooms([$this->aulaId]);
        $userId = $this->enableAfterOpening($exam, $this->aulaId);
        $user = User::findOrFail($userId);
        $snapshots = app(EntryControlSnapshotService::class);
        $snapshots->assertCanControl((int) $exam->id_examen, $user);

        $this->postJson("/api/examenes/{$exam->id_examen}/auxiliares-temporales/{$userId}/desactivar")->assertOk();

        $this->expectException(AuthorizationException::class);
        $snapshots->assertCanControl((int) $exam->id_examen, $user);
    }

    public function test_pierde_el_acceso_al_finalizar_el_examen(): void
    {
        $exam = $this->examWithRooms([$this->aulaId]);
        $userId = $this->enableAfterOpening($exam, $this->aulaId);
        $exam->forceFill(['estado' => Exam::EN_CURSO])->save();
        $this->postJson("/api/examenes/{$exam->id_examen}/finalizar")->assertOk();
        $this->actAsUserId($userId);

        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->aulaId))->assertStatus(409);
        $this->getJson("/api/examenes/{$exam->id_examen}/seguimiento-ingreso")->assertForbidden();
    }

    public function test_vencido_no_controla_el_ingreso(): void
    {
        $exam = $this->examWithRooms([$this->aulaId]);
        $userId = $this->enableAfterOpening($exam, $this->aulaId);
        $this->travelTo(app(TemporaryAssistantLifetime::class)->expiresAt($exam->fecha->toDateString())->addSecond());
        $this->actAsUserId($userId);

        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->aulaId))->assertForbidden();
    }

    public function test_solo_ve_su_examen_en_la_lista_de_control_y_en_mis_examenes(): void
    {
        $own = $this->examWithRooms([$this->aulaId], 'Propio');
        $other = $this->examWithRooms([$this->aulaId], 'Ajeno');
        $this->createTemporaryAssistant((int) $other->id_examen, $this->aulaId);
        $this->temporaryIn($own, $this->aulaId);

        $this->getJson('/api/control-ingreso/examenes')
            ->assertOk()
            ->assertJsonFragment(['id_examen' => (int) $own->id_examen])
            ->assertJsonMissing(['id_examen' => (int) $other->id_examen]);

        $this->getJson('/api/auxiliar/examenes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', (int) $own->id_examen);
    }

    public function test_otro_examen_responde_403_en_cada_endpoint_de_ingreso(): void
    {
        $own = $this->examWithRooms([$this->aulaId], 'Propio');
        $other = $this->examWithRooms([$this->aulaId], 'Ajeno');
        $this->temporaryIn($own, $this->aulaId);

        $this->getJson($this->url($other, 'contexto'))->assertForbidden();
        $this->getJson($this->url($other, 'buscar') . '?nombre=Estudiante&id_ambiente=' . $this->aulaId)
            ->assertForbidden();
        $this->getJson($this->url($other, 'estado'))->assertForbidden();
        $this->getJson($this->url($other, 'intentos') . '?id_ambiente=' . $this->aulaId)->assertForbidden();
        $this->postJson($this->url($other, 'verificar'), $this->verifyInput($this->aulaId))->assertForbidden();
        $this->postJson($this->url($other, 'confirmar-ingreso'), [
            'id_estudiante' => $this->student->id_estudiante,
            'id_ambiente' => $this->aulaId,
        ])->assertForbidden();
        $this->postJson($this->url($other, 'rechazar-ingreso'), [
            'id_estudiante' => $this->student->id_estudiante,
            'id_ambiente' => $this->aulaId,
            'motivo' => 'OTRO',
        ])->assertForbidden();
        $this->getJson($this->url($other, 'retrasos/solicitudes'))->assertForbidden();
        $this->getJson("/api/examenes/{$other->id_examen}/en-curso")->assertForbidden();

        $this->assertSame(0, DB::table('examen_estudiante')->where('id_examen', $other->id_examen)->count());
    }

    public function test_otro_ambiente_del_mismo_examen_responde_403(): void
    {
        $exam = $this->examWithRooms([$this->aulaId, $this->otraAulaId]);
        $this->temporaryIn($exam, $this->otraAulaId);

        $this->postJson($this->url($exam, 'verificar'), $this->verifyInput($this->aulaId))->assertForbidden();
        $this->postJson($this->url($exam, 'confirmar-ingreso'), [
            'id_estudiante' => $this->student->id_estudiante,
            'id_ambiente' => $this->aulaId,
        ])->assertForbidden();
        $this->assertSame(0, DB::table('examen_estudiante')->where('id_examen', $exam->id_examen)->count());
    }

    public function test_no_accede_a_ninguna_otra_funcion_del_sistema(): void
    {
        $exam = $this->examWithRooms([$this->aulaId]);
        $other = $this->examWithRooms([$this->aulaId], 'Ajeno');
        $this->temporaryIn($exam, $this->aulaId);

        foreach ([
            // Incidencias y beneficios solo se abren para su propio examen.
            "/api/incidencias/examenes/{$other->id_examen}/contexto",
            "/api/beneficios/examenes/{$other->id_examen}/contexto",
            '/api/docente/incidencias',
            '/api/docente/grupos',
            '/api/central-riesgo',
            "/api/examenes/{$exam->id_examen}/auxiliares",
            "/api/examenes/{$exam->id_examen}/auxiliares-temporales",
            "/api/grupos/{$this->grupoPropioId}/estudiantes",
        ] as $url) {
            $this->assertSame(403, $this->getJson($url)->status(), $url);
        }

        // La lista de exámenes solo trae los del docente (propios o como colaborador): para un temporal, ninguno.
        $this->getJson('/api/examenes')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/examenes/{$exam->id_examen}/cancelar")->assertForbidden();
        $this->postJson("/api/examenes/{$exam->id_examen}/auxiliares-temporales", [
            'nombre' => 'Otra', 'apellidos' => 'Persona', 'ci' => '9999999',
        ])->assertForbidden();
        $this->assertSame('PROGRAMADO', $exam->fresh()->estado);
    }
}
