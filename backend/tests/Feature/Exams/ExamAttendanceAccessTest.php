<?php

namespace Tests\Feature\Exams;

use App\Exceptions\Exams\ExamStateException;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\Role;
use App\Models\TemporaryAssistant;
use App\Models\User;
use App\Services\Exams\ExamAttendanceAccess;
use App\Services\Security\TemporaryAssistantLifetime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/** Comprueba el alcance de consulta antes de publicar el catálogo y el detalle. */
class ExamAttendanceAccessTest extends TestCase
{
    use AssignsIncidentRole;
    use DatabaseTransactions;
    use SeedsCollaboratorInvitations;
    use SeedsTemporaryAssistants;

    private ExamAttendanceAccess $access;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->access = app(ExamAttendanceAccess::class);
    }

    public function test_owner_and_accepted_collaborator_each_see_only_their_groups(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);

        $owner = $this->access->forExam(User::findOrFail($this->docenteId), $exam->id_examen);
        $collaborator = $this->access->eligibleExams(User::findOrFail($this->otroDocenteId))->sole();

        $this->assertSame([$this->grupoPropioId], $this->access->groupsFor($owner)->pluck('grupo.id_grupo')->all());
        $this->assertSame(
            [$this->grupoAjenoId],
            $this->access->groupsFor($collaborator)->pluck('grupo.id_grupo')->all()
        );
        $this->assertNull($owner->attendance_room_id);
        $this->assertSame($exam->id_examen, $collaborator->id_examen);
    }

    public function test_an_exam_requires_both_a_teacher_link_and_own_groups(): void
    {
        $withPendingInvitation = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($withPendingInvitation, $this->otroDocenteId);
        $withoutOwnGroups = $this->examForGroups([$this->grupoPropioId]);
        $this->createInvitation($withoutOwnGroups, $this->otroDocenteId, ExamInvitation::ACEPTADA);

        $collaborator = User::findOrFail($this->otroDocenteId);

        $this->assertFalse($this->access->eligibleExams($collaborator)->exists());
        $this->expectException(AuthorizationException::class);
        $this->access->forExam($collaborator, $withPendingInvitation->id_examen);
    }

    public function test_invited_role_sees_its_own_exam_and_only_its_own_groups(): void
    {
        $guestId = $this->guestId();
        $guestGroupId = $this->guestGroupId($guestId);
        $exam = $this->examForGroups([$this->grupoPropioId, $guestGroupId], ['id_usuario_docente' => $guestId]);

        $scope = $this->access->forExam(User::findOrFail($guestId), $exam->id_examen);

        $this->assertSame([$exam->id_examen], $this->eligibleIds($guestId));
        $this->assertSame([$guestGroupId], $this->access->groupsFor($scope)->pluck('grupo.id_grupo')->all());
        $this->assertNull($scope->attendance_room_id);
    }

    public function test_invited_role_sees_an_accepted_collaboration_only_in_its_groups(): void
    {
        $guestId = $this->guestId();
        $guestGroupId = $this->guestGroupId($guestId);
        $exam = $this->examForGroups([$this->grupoPropioId, $guestGroupId]);
        $this->createInvitation($exam, $guestId, ExamInvitation::ACEPTADA);

        $scope = $this->access->forExam(User::findOrFail($guestId), $exam->id_examen);

        $this->assertSame([$guestGroupId], $this->access->groupsFor($scope)->pluck('grupo.id_grupo')->all());
    }

    public function test_invited_role_is_denied_in_any_other_exam(): void
    {
        $guestId = $this->guestId();
        $guestGroupId = $this->guestGroupId($guestId);
        $foreign = $this->examForGroups([$this->grupoPropioId]);
        $pending = $this->examForGroups([$this->grupoPropioId, $guestGroupId]);
        $this->createInvitation($pending, $guestId);

        $this->assertSame([], $this->eligibleIds($guestId));
        $this->expectException(AuthorizationException::class);
        $this->access->forExam(User::findOrFail($guestId), $foreign->id_examen);
    }

    public function test_invited_role_with_a_pending_invitation_is_denied(): void
    {
        $guestId = $this->guestId();
        $pending = $this->examForGroups([$this->grupoPropioId, $this->guestGroupId($guestId)]);
        $this->createInvitation($pending, $guestId);

        $this->expectException(AuthorizationException::class);
        $this->access->forExam(User::findOrFail($guestId), $pending->id_examen);
    }

    public function test_eligibility_uses_official_state_and_opening_even_when_the_timer_expires(): void
    {
        $withoutOpening = $this->examForGroups([$this->grupoPropioId], ['estado' => Exam::PROGRAMADO]);
        $withOpening = $this->examForGroups([$this->grupoPropioId], array_merge(
            ['estado' => Exam::PROGRAMADO],
            $this->entryOpen()
        ));
        $inProgress = $this->examForGroups([$this->grupoPropioId]);
        $timerExpired = $this->examForGroups([$this->grupoPropioId], $this->entryOpen(true));
        $timerExpired->forceFill([
            'cronometro_iniciado_en' => now()->subMinutes(20),
            'cronometro_vence_en' => now()->subMinutes(5),
        ])->save();
        foreach ([Exam::FINALIZADO, Exam::CANCELADO] as $state) {
            $this->examForGroups([$this->grupoPropioId], array_merge(['estado' => $state], $this->entryOpen()));
        }

        $owner = User::findOrFail($this->docenteId);

        $this->assertSame(
            [$withOpening->id_examen, $inProgress->id_examen, $timerExpired->id_examen],
            $this->access->eligibleExams($owner)->orderBy('examen.id_examen')->get()->modelKeys()
        );
        $this->expectException(ExamStateException::class);
        $this->access->forExam($owner, $withoutOpening->id_examen);
    }

    public function test_outsiders_cannot_distinguish_an_ineligible_exam_from_an_inaccessible_exam(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], ['estado' => Exam::FINALIZADO]);

        $this->expectException(AuthorizationException::class);
        $this->access->forExam(User::findOrFail($this->otroDocenteId), $exam->id_examen);
    }

    public function test_assistant_is_scoped_to_the_enabling_collaborator_groups_and_assigned_room(): void
    {
        $exam = $this->examForGroups(
            [$this->grupoPropioId, $this->grupoAjenoId],
            [],
            [$this->aulaId, $this->otraAulaId]
        );
        $invitation = $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $assistant = $this->groupAssistant();
        $this->assignAssistant($exam, $assistant, $this->otroDocenteId, $this->otraAulaId);

        $scope = $this->access->forExam($assistant, $exam->id_examen);

        $this->assertSame($this->otroDocenteId, $scope->attendance_teacher_id);
        $this->assertSame($this->otraAulaId, $scope->attendance_room_id);
        $this->assertSame([$this->grupoAjenoId], $this->access->groupsFor($scope)->pluck('grupo.id_grupo')->all());

        $invitation->delete();

        $this->assertFalse($this->access->eligibleExams($assistant)->exists());
        $this->expectException(AuthorizationException::class);
        $this->access->forExam($assistant, $exam->id_examen);
    }

    public function test_room_is_required_even_when_an_exam_has_only_one_room(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], [], [$this->aulaId]);
        $assistant = $this->groupAssistant();
        $this->assignAssistant($exam, $assistant, $this->docenteId, null);

        $this->assertFalse($this->access->eligibleExams($assistant)->exists());
        $this->expectException(AuthorizationException::class);
        $this->access->forExam($assistant, $exam->id_examen);
    }

    public function test_each_read_uses_the_current_assignment(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], [], [$this->aulaId, $this->otraAulaId]);
        $assistant = $this->groupAssistant();
        $this->assignAssistant($exam, $assistant, $this->docenteId, $this->aulaId);
        $assignment = ExamAssistant::forExamAndAssistant($exam->id_examen, $assistant->id_usuario);

        $this->assertSame($this->aulaId, $this->access->forExam($assistant, $exam->id_examen)->attendance_room_id);

        $assignment->update(['id_ambiente' => $this->otraAulaId]);

        $this->assertSame($this->otraAulaId, $this->access->forExam($assistant, $exam->id_examen)->attendance_room_id);

        $assignment->delete();

        $this->expectException(AuthorizationException::class);
        $this->access->forExam($assistant, $exam->id_examen);
    }

    public function test_each_read_rechecks_the_role_even_if_the_previous_role_is_loaded(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        $owner = User::with('activeRoles')->findOrFail($this->docenteId);
        $this->assertSame($exam->id_examen, $this->access->forExam($owner, $exam->id_examen)->id_examen);

        DB::table('usuario_rol')->where('id_usuario', $owner->id_usuario)->update(['fecha_fin' => now()]);

        $this->expectException(AuthorizationException::class);
        $this->access->forExam($owner, $exam->id_examen);
    }

    public function test_temporary_assistant_is_limited_to_the_exam_of_the_official_profile(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId], [], [$this->aulaId]);
        $differentExam = $this->examForGroups([$this->grupoPropioId], [], [$this->aulaId]);
        $assistant = $this->createTemporaryAssistant($exam->id_examen, $this->aulaId);
        $this->assignAssistant(
            $differentExam,
            $assistant,
            $this->docenteId,
            $this->aulaId,
            ExamAssistant::TYPE_TEMPORARY
        );

        $scope = $this->access->eligibleExams($assistant)->sole();

        $this->assertSame($exam->id_examen, $scope->id_examen);
        $this->assertSame($this->aulaId, $scope->attendance_room_id);
        $this->assertSame([$this->grupoPropioId], $this->access->groupsFor($scope)->pluck('grupo.id_grupo')->all());
        $this->expectException(AuthorizationException::class);
        $this->access->forExam($assistant, $differentExam->id_examen);
    }

    public function test_expired_temporary_assistant_is_denied_before_the_account_is_closed(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], [], [$this->aulaId]);
        $assistant = $this->createTemporaryAssistant($exam->id_examen, $this->aulaId);
        $expiresAt = app(TemporaryAssistantLifetime::class)->expiresAt($exam->fecha->toDateString());

        $this->travelTo($expiresAt->copy()->subSecond());
        $this->assertSame($exam->id_examen, $this->access->forExam($assistant, $exam->id_examen)->id_examen);

        $this->travelTo($expiresAt->copy()->addSecond());

        try {
            $this->access->forExam($assistant, $exam->id_examen);
            $this->fail('El auxiliar temporal vencido conserva acceso al examen.');
        } catch (AuthorizationException $exception) {
            $this->assertNull(TemporaryAssistant::findOrFail($assistant->id_usuario)->fecha_fin);
        }
    }

    public function test_closed_temporary_profile_is_denied_before_its_scheduled_expiry(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], [], [$this->aulaId]);
        $assistant = $this->createTemporaryAssistant($exam->id_examen, $this->aulaId, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->access->eligibleExams($assistant)->exists();
    }

    private function guestId(): string
    {
        return $this->createTeacherAccount('Marta', 'Núñez', '202611012', $this->calculoId, [
            'rol' => Role::INVITADO,
        ]);
    }

    private function guestGroupId(string $guestId): int
    {
        return (int) DB::table('grupo')->where('id_usuario_docente', $guestId)->value('id_grupo');
    }

    /** @return list<int> */
    private function eligibleIds(string $userId): array
    {
        return $this->access->eligibleExams(User::findOrFail($userId))->pluck('examen.id_examen')->all();
    }

    private function examForGroups(array $groupIds, array $overrides = [], array $roomIds = []): Exam
    {
        $exam = $this->createExam(array_merge(['estado' => Exam::EN_CURSO], $overrides), $roomIds);
        $exam->groups()->attach($groupIds);

        return $exam;
    }

    private function groupAssistant(): User
    {
        $this->assignAuxiliarRole($this->mariaId);

        return User::findOrFail($this->mariaId);
    }

    private function assignAssistant(
        Exam $exam,
        User $assistant,
        string $teacherId,
        ?int $roomId,
        string $type = ExamAssistant::TYPE_GROUP
    ): void {
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $assistant->id_usuario,
            'id_usuario_docente_habilita' => $teacherId,
            'id_ambiente' => $roomId,
            'tipo' => $type,
        ]);
    }
}
