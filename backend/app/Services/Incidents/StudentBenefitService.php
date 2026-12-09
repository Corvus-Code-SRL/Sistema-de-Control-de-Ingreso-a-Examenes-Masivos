<?php

namespace App\Services\Incidents;

use App\Exceptions\Exams\ExamStateException;
use App\Models\Exam;
use App\Models\StudentBenefit;
use App\Models\User;
use App\Services\Exams\ExamExpulsionService;
use App\Services\Security\AuditLogService;
use Illuminate\Support\Facades\DB;

/**
 * Registra que un estudiante presente tiene un beneficio durante el examen en curso (HU-057).
 * Es único por examen y estudiante, no se elimina y queda firmado por quien lo registró.
 */
class StudentBenefitService
{
    public const MESSAGE_NOT_IN_PROGRESS = 'Solo se pueden registrar beneficios con el examen en curso.';

    public function __construct(
        private ExamControlAccessService $access,
        private ExamExpulsionService $expulsions,
        private AuditLogService $audit
    ) {
    }

    public function register(int $examId, int $studentId, User $actor): StudentBenefit
    {
        return DB::transaction(function () use ($examId, $studentId, $actor) {
            // Mismo orden de bloqueo que incidencias y cierre: examen, luego asistencia.
            $exam = Exam::query()->whereKey($examId)->lockForUpdate()->firstOrFail();
            $scope = $this->access->roomScope($exam, $actor);
            $this->access->assertInStates($exam, [Exam::EN_CURSO], $this->notInProgressMessage($exam));

            $attendance = DB::table('examen_estudiante')->where('id_examen', $examId)
                ->where('id_estudiante', $studentId)->lockForUpdate()->first();

            if ($attendance === null || $attendance->id_ambiente === null) {
                throw new ExamStateException('El estudiante no tiene un ingreso registrado en este examen.');
            }

            $this->access->assertRoomAllowed($exam, (int) $attendance->id_ambiente, $scope);
            $this->expulsions->assertNotExpelled($attendance->expulsado_en);

            if (! in_array($attendance->estado_ingreso, ['INGRESO', 'CON_RETRASO'], true)) {
                throw new ExamStateException('Solo puede registrar un beneficio a un estudiante presente.');
            }

            if (StudentBenefit::query()->where('id_examen', $examId)->where('id_estudiante', $studentId)->exists()) {
                throw new ExamStateException('El estudiante ya tiene un beneficio registrado en este examen.');
            }

            $attributes = [
                'id_examen' => $examId,
                'id_estudiante' => $studentId,
                'id_usuario_otorgante' => $actor->id_usuario,
                'registrado_en' => now('UTC')->format('Y-m-d H:i:sP'),
            ];
            $benefit = StudentBenefit::query()->create($attributes);

            $this->audit->registrar(
                'REGISTRAR_ESTUDIANTE_BENEFICIO',
                'estudiante_beneficio',
                null,
                array_merge($attributes, ['id_beneficio' => (int) $benefit->id_beneficio]),
                $actor->id_usuario
            );

            return $benefit;
        });
    }

    private function notInProgressMessage(Exam $exam): string
    {
        return $exam->estado === Exam::FINALIZADO
            ? 'El examen ya finalizó; no se pueden registrar beneficios.'
            : self::MESSAGE_NOT_IN_PROGRESS;
    }
}
