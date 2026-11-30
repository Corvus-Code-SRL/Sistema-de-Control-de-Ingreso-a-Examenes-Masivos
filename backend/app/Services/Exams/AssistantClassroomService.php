<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamAssistantNotFoundException;
use App\Exceptions\Exams\ExamOwnershipException;
use App\Exceptions\Exams\ExamStateException;
use App\Models\Exam;
use App\Services\EntryControl\CloseOrdinaryEntryService;
use App\Models\ExamAssistant;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\Security\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asigna a cada auxiliar habilitado el ambiente del examen donde controlará el ingreso (HU-09).
 *
 * La asignación y la reasignación solo se permiten mientras el examen está PROGRAMADO:
 * desde que se abre el control de ingreso quedan fijas, igual que la información general
 * del examen (HU-24).
 */
class AssistantClassroomService
{
    /** Estados en los que el auxiliar todavía tiene un examen por controlar. */
    private const ACTIVE_STATES = [Exam::PROGRAMADO, Exam::EN_CURSO];

    private AuditLogService $auditLog;
    private AssistantAvailabilityService $availability;

    public function __construct(
        AuditLogService $auditLog,
        AssistantAvailabilityService $availability
    ) {
        $this->auditLog = $auditLog;
        $this->availability = $availability;
    }

    /**
     * Auxiliares habilitados del examen con su ambiente, los ambientes del examen, su estado
     * y si todavía se pueden cambiar. Todo en cuatro consultas, sin importar cuántos auxiliares haya.
     *
     * @return array{estado: string, editable: bool, classrooms: Collection, assistants: Collection}
     */
    public function listForExam(Exam $exam, string $teacherId): array
    {
        $this->assertOwnedBy($exam, $teacherId);

        $assistants = $exam->assistants()
            ->ofGroup()
            ->with(['assistant', 'classroom'])
            ->get()
            ->sortBy(fn (ExamAssistant $assistant) => $assistant->assistant->nombre_completo)
            ->values();

        return [
            'estado'     => $exam->estado,
            'editable'   => $exam->estado === Exam::PROGRAMADO
                && ! CloseOrdinaryEntryService::hasOpened((int) $exam->id_examen),
            'classrooms' => $exam->classrooms()->orderBy('nro_aula')->get(),
            'assistants' => $assistants,
        ];
    }

    /**
     * Asigna o reasigna el ambiente de un auxiliar. Las validaciones van en este orden:
     * docente propietario (403), examen programado (409), auxiliar habilitado (404) y
     * ambiente del examen (422). Si alguna falla, la asignación anterior se conserva.
     */
    public function assign(Exam $exam, string $userId, int $classroomId, string $teacherId): ExamAssistant
    {
        return DB::transaction(function () use ($exam, $userId, $classroomId, $teacherId) {
            // Mismo orden de bloqueos que en HU-029: auxiliar y después examen.
            DB::table('usuario')
                ->where('id_usuario', $userId)
                ->lockForUpdate()
                ->first();

            // Serializa esta operación con las demás que bloquean el examen (edición y cancelación).
            $exam = Exam::query()->whereKey($exam->id_examen)->lockForUpdate()->firstOrFail();

            $this->assertOwnedBy($exam, $teacherId);

            if ($exam->estado !== Exam::PROGRAMADO || CloseOrdinaryEntryService::hasOpened((int) $exam->id_examen)) {
                throw new ExamStateException($this->notEditableMessage($exam->estado));
            }

            $assistant = ExamAssistant::forExamAndAssistant($exam->id_examen, $userId)
                ->ofGroup()
                ->lockForUpdate()
                ->first();

            if ($assistant === null) {
                throw new ExamAssistantNotFoundException();
            }

            $belongsToExam = $exam->classrooms()
                ->where('ambiente.id_ambiente', $classroomId)
                ->exists();

            if (! $belongsToExam) {
                throw ValidationException::withMessages([
                    'id_ambiente' => 'El ambiente seleccionado no pertenece a este examen.',
                ]);
            }

            // HU-030: la asignación debe ser compatible con otros exámenes.
            $this->availability->assertAvailable($exam, $userId, $classroomId);

            if ($assistant->id_ambiente !== $classroomId) {
                ExamAssistant::forExamAndAssistant($exam->id_examen, $userId)
                    ->update(['id_ambiente' => $classroomId]);

                $this->auditLog->registrar(
                    'MODIFICAR',
                    'examen_auxiliar',
                    $this->auditValues($exam->id_examen, $userId, $assistant->id_ambiente),
                    $this->auditValues($exam->id_examen, $userId, $classroomId),
                    $teacherId
                );
            }

            return ExamAssistant::forExamAndAssistant($exam->id_examen, $userId)
                ->with(['assistant', 'classroom'])
                ->firstOrFail();
        });
    }

    /**
     * Exámenes vigentes del auxiliar con su ambiente, del más próximo al más lejano.
     * Los cancelados y finalizados no se muestran: ya no hay ingreso que controlar.
     *
     * Si el docente no le asignó ambiente y el examen tiene uno solo, se muestra ese: es el que
     * el control de ingreso ya le da (EntryControlSnapshotService::controlRoomOf). Se resuelve
     * en memoria y se marca con `ambiente_por_defecto`; nunca se escribe en examen_auxiliar.
     */
    public function listForAssistant(string $userId): Collection
    {
        return $this->assistantAssignments($userId, false);
    }

    public function listScheduleForAssistant(string $userId): BaseCollection
    {
        return $this->assistantAssignments($userId, true)
            ->filter(fn (ExamAssistant $assignment) => $assignment->classroom !== null)
            ->pluck('exam');
    }

    private function assistantAssignments(string $userId, bool $includeRecentClosures): Collection
    {
        $assignments = ExamAssistant::query()
            ->select('examen_auxiliar.*')
            ->join('examen', 'examen.id_examen', '=', 'examen_auxiliar.id_examen')
            ->where('examen_auxiliar.id_usuario', $userId)
            ->where(function ($query) use ($includeRecentClosures): void {
                $query->whereIn('examen.estado', self::ACTIVE_STATES);
                if ($includeRecentClosures) {
                    $query->orWhere(fn ($closed) => $closed->where('examen.estado', Exam::FINALIZADO)
                        ->where('examen.fin_real_en', '>=', now('UTC')->subDay()->toIso8601String()));
                }
            })
            ->orderBy('examen.fecha')
            ->orderBy('examen.hora_inicio')
            ->with(['exam.classrooms', 'classroom'])
            ->when(! $includeRecentClosures, fn ($query) => $query->with('exam.subject'))
            ->get();

        return $assignments->each(fn (ExamAssistant $assignment) => $this->applyDefaultClassroom($assignment));
    }

    private function applyDefaultClassroom(ExamAssistant $assignment): void
    {
        if ($assignment->id_ambiente !== null) {
            return;
        }

        $rooms = $assignment->exam->classrooms;
        $roomId = EntryControlSnapshotService::controlRoomOf(
            null,
            $rooms->map(fn ($room) => ['id_ambiente' => (int) $room->id_ambiente])->all()
        );

        if ($roomId === null) {
            return;
        }

        $assignment->setRelation('classroom', $rooms->firstWhere('id_ambiente', $roomId));
        $assignment->setAttribute('ambiente_por_defecto', true);
    }

    private function assertOwnedBy(Exam $exam, string $teacherId): void
    {
        if ((string) $exam->id_usuario_docente !== $teacherId) {
            throw new ExamOwnershipException();
        }
    }

    private function notEditableMessage(string $status): string
    {
        return $status === Exam::CANCELADO
            ? 'El examen está cancelado: los ambientes de los auxiliares ya no pueden modificarse.'
            : 'El control de ingreso del examen ya se inició: los ambientes de los auxiliares quedaron fijos.';
    }

    private function auditValues(int $examId, string $userId, ?int $classroomId): array
    {
        return [
            'id_examen'   => $examId,
            'id_usuario'  => $userId,
            'id_ambiente' => $classroomId,
        ];
    }
}
