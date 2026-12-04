<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\Group;
use App\Models\Role;
use App\Models\StudentExam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/** Comprueba el contrato y el alcance del catálogo de seguimiento. */
class ExamAttendanceIndexTest extends TestCase
{
    use AssignsIncidentRole;
    use DatabaseTransactions;
    use SeedsCollaboratorInvitations;
    use SeedsTemporaryAssistants;

    private const URL = '/api/examenes/seguimiento-ingreso';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
    }

    public function test_catalog_returns_only_the_card_fields_and_scheduled_time(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], [$this->aulaId]);

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => [[
            'id_examen' => $exam->id_examen,
            'nombre_examen' => $exam->nombre_examen,
            'materia' => ['id_materia' => $this->calculoId, 'nombre' => 'Calculo II', 'codigo' => 'MAT-102'],
            'grupos' => [$this->groupSummary($this->grupoPropioId)],
            'ambientes' => [['id_ambiente' => $this->aulaId, 'nro_aula' => '691A']],
            'fecha' => $exam->fecha->toDateString(),
            'hora_inicio' => '08:00',
            'hora_fin' => '09:30',
            'estado' => Exam::EN_CURSO,
            'ingreso_abierto_en' => null,
        ]]]);
    }

    public function test_catalog_uses_official_state_and_opening_regardless_of_the_timer(): void
    {
        $groupIds = [$this->grupoPropioId];
        $this->examForGroups($groupIds, [], ['estado' => Exam::PROGRAMADO]);
        $scheduled = $this->examForGroups($groupIds, [], array_merge(
            ['estado' => Exam::PROGRAMADO, 'hora_inicio' => '07:00'],
            $this->entryOpen()
        ));
        $inProgress = $this->examForGroups($groupIds, [], $this->entryOpen(true));
        $inProgress->forceFill([
            'cronometro_iniciado_en' => now()->subMinutes(30),
            'cronometro_vence_en' => now()->subMinutes(5),
        ])->save();
        $finished = $this->examForGroups($groupIds, [], array_merge(['estado' => Exam::FINALIZADO], $this->entryOpen()));
        $this->examForGroups($groupIds, [], array_merge(['estado' => Exam::CANCELADO], $this->entryOpen()));

        // Los finalizados van al final.
        $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.id_examen', $finished->id_examen)
            ->assertJsonPath('data.0.id_examen', $scheduled->id_examen)
            ->assertJsonPath('data.0.ingreso_abierto_en', $scheduled->fresh()->ingreso_abierto_en->toIso8601String())
            ->assertJsonPath('data.1.id_examen', $inProgress->id_examen)
            ->assertJsonPath('data.1.hora_fin', '09:30');
    }

    public function test_shared_exam_cards_show_every_group_and_room_to_both_teachers(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId], [$this->aulaId, $this->otraAulaId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $this->enrollStudents($this->grupoAjenoId, 1);
        $this->registerEntry($exam, $this->grupoPropioId, $this->aulaId);
        $this->registerEntry($exam, $this->grupoAjenoId, $this->otraAulaId);
        $this->examForGroups([$this->grupoAjenoId], [], ['id_usuario_docente' => $this->otroDocenteId]);
        $groups = $this->groupSummaries([$this->grupoPropioId, $this->grupoAjenoId]);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.grupos', $groups)
            ->assertJsonPath('data.0.ambientes', $this->bothRooms());

        $this->actAsTeacher($this->otroDocenteId);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.grupos', $groups)
            ->assertJsonPath('data.0.ambientes', $this->bothRooms());
    }

    public function test_teacher_card_leaves_rooms_empty_when_no_link_can_be_established(): void
    {
        $this->examForGroups([$this->grupoPropioId], [$this->aulaId, $this->otraAulaId]);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ambientes', []);
    }

    public function test_teacher_cards_only_show_resolved_rooms_from_current_plans(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId], [$this->aulaId, $this->otraAulaId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $this->enrollStudents($this->grupoAjenoId, 1);

        $groupRooms = [
            $this->grupoPropioId => $this->aulaId,
            $this->grupoAjenoId => $this->otraAulaId,
        ];

        foreach ($groupRooms as $groupId => $room) {
            $studentId = DB::table('grupo_estudiante')->where('id_grupo', $groupId)->value('id_estudiante');
            DB::table('distribucion_ambiente')->insert([
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_ambiente' => $room,
                'id_usuario_asignador' => $this->docenteId,
                'asignado_en' => now(),
            ]);
        }

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.ambientes', $this->bothRooms());

        $this->actAsTeacher($this->otroDocenteId);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.ambientes', $this->bothRooms());

        $exam->forceFill(['distribucion_suspendida_en' => now()])->save();

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.ambientes', []);
        $this->assertDatabaseCount('distribucion_ambiente', 2);
    }

    public function test_permanent_assistant_cards_keep_each_exams_assignment_separate(): void
    {
        $groups = [$this->grupoPropioId, $this->grupoAjenoId];
        $rooms = [$this->aulaId, $this->otraAulaId];
        $first = $this->examForGroups($groups, $rooms);
        $second = $this->examForGroups($groups, $rooms);
        $this->createInvitation($second, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $this->assignAuxiliarRole($this->mariaId);
        $this->assignAssistant($first, $this->docenteId, $this->aulaId);
        $this->assignAssistant($second, $this->otroDocenteId, $this->otraAulaId);
        $this->actAsUserId($this->mariaId);

        $summaries = $this->groupSummaries($groups);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.grupos', $summaries)
            ->assertJsonPath('data.0.ambientes', [['id_ambiente' => $this->aulaId, 'nro_aula' => '691A']])
            ->assertJsonPath('data.1.grupos', $summaries)
            ->assertJsonPath('data.1.ambientes', [['id_ambiente' => $this->otraAulaId, 'nro_aula' => '692B']]);
    }

    public function test_assistant_without_an_assigned_room_uses_the_only_room_but_never_chooses_one(): void
    {
        $single = $this->examForGroups([$this->grupoPropioId], [$this->aulaId]);
        $several = $this->examForGroups([$this->grupoPropioId], [$this->aulaId, $this->otraAulaId]);
        $this->assignAuxiliarRole($this->mariaId);
        $this->assignAssistant($single, $this->docenteId, null);
        $this->assignAssistant($several, $this->docenteId, null);
        $this->actAsUserId($this->mariaId);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', $single->id_examen);
        $this->getJson("/api/examenes/{$several->id_examen}/seguimiento-ingreso")->assertForbidden();
    }

    public function test_temporary_assistant_can_list_only_the_assigned_exam_and_room(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId], [$this->aulaId, $this->otraAulaId]);
        $this->examForGroups([$this->grupoPropioId], [$this->otraAulaId]);
        $assistant = $this->createTemporaryAssistant($exam->id_examen, $this->otraAulaId);
        $this->actingAs($assistant);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_examen', $exam->id_examen)
            ->assertJsonPath('data.0.grupos', $this->groupSummaries([$this->grupoPropioId, $this->grupoAjenoId]))
            ->assertJsonPath('data.0.ambientes', [['id_ambiente' => $this->otraAulaId, 'nro_aula' => '692B']]);
    }

    public function test_invited_role_lists_only_its_own_and_collaborating_exams(): void
    {
        $guestId = $this->createTeacherAccount('Marta', 'Núñez', 'INV4821', $this->calculoId, [
            'rol' => Role::INVITADO,
        ]);
        $groupId = (int) DB::table('grupo')->where('id_usuario_docente', $guestId)->value('id_grupo');
        $own = $this->examForGroups([$groupId], [$this->aulaId], ['id_usuario_docente' => $guestId]);
        $collaboration = $this->examForGroups([$this->grupoPropioId, $groupId], [$this->aulaId]);
        $this->createInvitation($collaboration, $guestId, ExamInvitation::ACEPTADA);
        $pending = $this->examForGroups([$this->grupoPropioId, $groupId], [$this->aulaId]);
        $this->createInvitation($pending, $guestId);
        $this->examForGroups([$this->grupoPropioId], [$this->aulaId]);
        $this->actAsUserId($guestId);

        $response = $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(
            [$own->id_examen, $collaboration->id_examen],
            array_column($response->json('data'), 'id_examen')
        );
        $groups = collect($response->json('data'))->keyBy('id_examen');
        $this->assertSame([$this->groupSummary($groupId)], $groups[$own->id_examen]['grupos']);
        $this->assertSame(
            $this->groupSummaries([$this->grupoPropioId, $groupId]),
            $groups[$collaboration->id_examen]['grupos']
        );
    }

    public function test_catalog_requires_authentication(): void
    {
        $this->actAsGuest();

        $this->getJson(self::URL)->assertUnauthorized();
    }

    private function examForGroups(array $groupIds, array $roomIds = [], array $overrides = []): Exam
    {
        $exam = $this->createExam(array_merge(['estado' => Exam::EN_CURSO], $overrides), $roomIds);
        $exam->groups()->attach($groupIds);

        return $exam;
    }

    private function groupSummary(int $groupId): array
    {
        return ['id_grupo' => $groupId, 'num_grupo' => Group::findOrFail($groupId)->num_grupo];
    }

    private function groupSummaries(array $groupIds): array
    {
        return Group::query()->whereKey($groupIds)->orderBy('num_grupo')->orderBy('id_grupo')->get()
            ->map(fn (Group $group) => ['id_grupo' => $group->id_grupo, 'num_grupo' => $group->num_grupo])
            ->all();
    }

    private function bothRooms(): array
    {
        return [
            ['id_ambiente' => $this->aulaId, 'nro_aula' => '691A'],
            ['id_ambiente' => $this->otraAulaId, 'nro_aula' => '692B'],
        ];
    }

    private function registerEntry(Exam $exam, int $groupId, int $roomId): void
    {
        $studentId = DB::table('grupo_estudiante')->where('id_grupo', $groupId)->value('id_estudiante');

        StudentExam::create([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_grupo' => $groupId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::INGRESO,
            'hora_ingreso' => '08:00',
            'id_ambiente' => $roomId,
        ]);
    }

    private function assignAssistant(Exam $exam, string $teacherId, ?int $roomId): void
    {
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->mariaId,
            'id_usuario_docente_habilita' => $teacherId,
            'id_ambiente' => $roomId,
            'tipo' => ExamAssistant::TYPE_GROUP,
        ]);
    }
}
