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
use Illuminate\Support\Facades\DB;

/**
 * Resuelve qué exámenes y qué ambiente puede consultar un usuario en el seguimiento de ingreso (HU-066).
 *
 * El docente (creador o colaborador) ve todos los grupos y ambientes. El auxiliar ve los exámenes donde está
 * habilitado, limitados a su ambiente. El temporal pierde el examen en cuanto finaliza (HU-067, criterio 9).
 */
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
            throw new ExamStateException('El examen no está disponible para el seguimiento de ingreso.');
        }

        throw new AuthorizationException();
    }

    private function applyEligibility(Builder $query): Builder
    {
        return $query->where(function (Builder $exams): void {
            $exams->whereIn('examen.estado', [Exam::EN_CURSO, Exam::FINALIZADO])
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
            ->selectRaw('NULL::integer AS attendance_room_id')
            ->where(fn (Builder $exams) => $this->collaborators->whereTaughtBy($exams, $teacherId));
    }

    private function assistantExams(Builder $query, string $assistantId, string $assignmentType): Builder
    {
        // Sin ambiente asignado solo controla si el examen tiene uno solo (como en el control de ingreso).
        $onlyRooms = DB::table('examen_ambiente')
            ->selectRaw('id_examen, MIN(id_ambiente) AS id_ambiente')
            ->groupBy('id_examen')
            ->havingRaw('COUNT(*) = 1');
        $room = 'COALESCE(asignacion.id_ambiente, ambiente_unico.id_ambiente)';

        return $query
            ->join('examen_auxiliar as asignacion', 'asignacion.id_examen', '=', 'examen.id_examen')
            ->leftJoinSub($onlyRooms, 'ambiente_unico', 'ambiente_unico.id_examen', '=', 'examen.id_examen')
            ->selectRaw("{$room} AS attendance_room_id")
            ->where('asignacion.id_usuario', $assistantId)
            ->where('asignacion.tipo', $assignmentType)
            ->whereRaw("{$room} IS NOT NULL")
            // La habilitación vale mientras quien la dio sea el creador o un colaborador que aceptó.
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
            ->whereKey($profile->id_examen)
            ->where('examen.estado', '<>', Exam::FINALIZADO);
    }
}
