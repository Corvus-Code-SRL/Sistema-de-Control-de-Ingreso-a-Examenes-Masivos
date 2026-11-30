<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamStateException;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\TemporaryAssistantLifetime;
use App\Services\Security\UserRoleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Resuelve los exámenes, grupos y ambientes que puede consultar un usuario en HU-066. */
class ExamAttendanceAccess
{
    public function __construct(
        private UserRoleService $roles,
        private ExamCollaboratorService $collaborators,
        private TemporaryAssistantLifetime $temporaryLifetime
    ) {
    }

    /** @return Builder<Exam> */
    public function eligibleExams(User $actor): Builder
    {
        return $this->applyEligibility($this->examsInScope($actor));
    }

    public function forExam(User $actor, int $examId): Exam
    {
        $query = $this->examsInScope($actor)->whereKey($examId);
        $exam = $this->applyEligibility(clone $query)->first();

        if ($exam !== null) {
            return $exam;
        }

        if ($query->exists()) {
            throw new ExamStateException('El examen ya no está disponible para el seguimiento de ingreso.');
        }

        throw new AuthorizationException();
    }

    /** Grupos propios del docente en un examen obtenido mediante este servicio. */
    public function groupsFor(Exam $exam): BelongsToMany
    {
        return $exam->groups()->where('grupo.id_usuario_docente', $exam->attendance_teacher_id);
    }

    private function applyEligibility(Builder $query): Builder
    {
        return $query->where(function (Builder $exams): void {
            $exams->where('examen.estado', Exam::EN_CURSO)
                ->orWhere(function (Builder $scheduled): void {
                    $scheduled->where('examen.estado', Exam::PROGRAMADO)
                        ->whereNotNull('examen.ingreso_abierto_en');
                });
        });
    }

    private function examsInScope(User $actor): Builder
    {
        $currentActor = User::query()->activos()->with('activeRoles')->find($actor->id_usuario);
        $role = $currentActor === null ? null : $this->roles->findActiveRole($currentActor)?->nombre_rol;

        if (! in_array($role, $this->roles->rolesFor('exam_attendance'), true)) {
            throw new AuthorizationException();
        }

        $query = Exam::query()->select('examen.*')->whereDoesntHave('admissionExam');

        return match ($role) {
            Role::DOCENTE, Role::INVITADO => $this->teacherExams($query, $currentActor->id_usuario),
            Role::AUXILIAR => $this->assistantExams($query, $currentActor->id_usuario, ExamAssistant::TYPE_GROUP),
            Role::AUXILIAR_TEMPORAL => $this->temporaryAssistantExams($query, $currentActor),
            default => throw new AuthorizationException(),
        };
    }

    private function teacherExams(Builder $query, string $teacherId): Builder
    {
        return $query
            ->selectRaw('CAST(? AS uuid) AS attendance_teacher_id, NULL::integer AS attendance_room_id', [$teacherId])
            ->where(fn (Builder $exams) => $this->collaborators->whereTaughtBy($exams, $teacherId))
            ->whereHas('groups', fn (Builder $groups) => $groups->where('grupo.id_usuario_docente', $teacherId));
    }

    private function assistantExams(Builder $query, string $assistantId, string $assignmentType): Builder
    {
        return $query
            ->join('examen_auxiliar as asignacion', 'asignacion.id_examen', '=', 'examen.id_examen')
            ->addSelect([
                'asignacion.id_usuario_docente_habilita as attendance_teacher_id',
                'asignacion.id_ambiente as attendance_room_id',
            ])
            ->where('asignacion.id_usuario', $assistantId)
            ->where('asignacion.tipo', $assignmentType)
            // La FK compuesta comprueba que el ambiente asignado pertenece al examen.
            ->whereNotNull('asignacion.id_ambiente')
            ->whereHas('groups', function (Builder $groups): void {
                $groups->whereColumn('grupo.id_usuario_docente', 'asignacion.id_usuario_docente_habilita');
            })
            ->where(function (Builder $exams): void {
                $exams->whereColumn('examen.id_usuario_docente', 'asignacion.id_usuario_docente_habilita')
                    ->orWhereHas('examInvitations', function (Builder $invitations): void {
                        $invitations->whereColumn('id_docente_invitado', 'asignacion.id_usuario_docente_habilita')
                            ->where('estado', ExamInvitation::ACEPTADA);
                    });
            });
    }

    private function temporaryAssistantExams(Builder $query, User $actor): Builder
    {
        $profile = $this->temporaryLifetime->profileOf($actor);

        if (
            $profile === null
            || $this->temporaryLifetime->stateOf($profile, $profile->exam->fecha->toDateString())
                !== TemporaryAssistantLifetime::STATE_ACTIVE
        ) {
            throw new AuthorizationException();
        }

        return $this->assistantExams($query, $actor->id_usuario, ExamAssistant::TYPE_TEMPORARY)
            ->whereKey($profile->id_examen);
    }
}
