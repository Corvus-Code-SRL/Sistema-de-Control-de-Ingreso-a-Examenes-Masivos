<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamStateException;
use App\Models\Exam;
use App\Services\Security\AuditLogService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamScheduleExtensionService
{
    public function __construct(
        private ExamTimingService $timing,
        private ExamService $exams,
        private AuditLogService $auditLog
    ) {
    }

    public function extend(Exam $exam, string $teacherId, int $minutes): Exam
    {
        return DB::transaction(function () use ($exam, $teacherId, $minutes): Exam {
            $locked = Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();
            if ((string) $locked->id_usuario_docente !== $teacherId) {
                throw new AuthorizationException('No tiene autorización para ampliar el horario de este examen.');
            }

            if ($locked->estado !== Exam::EN_CURSO || $locked->duracion === null) {
                throw new ExamStateException(
                    'Solo puede ampliar el horario de un examen en curso con horario programado.'
                );
            }

            if ($this->timing->hasScheduleExtension($locked)) {
                throw new ExamStateException('El horario de este examen ya fue ampliado.');
            }

            $scheduledEnd = $this->timing->endsAt($locked);
            $now = Carbon::now('UTC');
            if ($now->lessThan($scheduledEnd)) {
                throw new ExamStateException('Puede ampliar el horario al alcanzar el fin programado.');
            }
            $deadline = $this->timing->finishesAutomaticallyAt($locked);
            $this->assertBeforeAutomaticClose($now, $deadline);

            if ($locked->duracion + $minutes > Exam::MAX_DURATION_MINUTES) {
                throw ValidationException::withMessages([
                    'minutos_adicionales' => ['La duración total con la ampliación debe ser menor a 24 horas.'],
                ]);
            }

            $locked->minutos_ampliacion = $minutes;
            $effectiveEnd = $this->timing->effectiveEndsAt($locked);
            $this->exams->assertExtensionRoomsAvailable($locked, $scheduledEnd, $effectiveEnd);

            // La comprobación de ambientes puede esperar a que otra transacción libere sus bloqueos.
            $now = Carbon::now('UTC');
            $this->assertBeforeAutomaticClose($now, $deadline);
            $locked->ampliado_en = $now;
            $locked->save();

            $this->auditLog->registrar(
                'MODIFICAR',
                'examen',
                ['id_examen' => $locked->id_examen, 'fin_programado_en' => $scheduledEnd->toIso8601String()],
                [
                    'id_examen' => $locked->id_examen,
                    'evento' => 'AMPLIACION_HORARIO',
                    'ampliado_en' => $now->toIso8601String(),
                    'fin_vigente_en' => $effectiveEnd->toIso8601String(),
                    'minutos_adicionales' => $minutes,
                ],
                $teacherId
            );

            return $locked;
        });
    }

    private function assertBeforeAutomaticClose(Carbon $now, Carbon $deadline): void
    {
        if ($now->greaterThanOrEqualTo($deadline)) {
            throw new ExamStateException('El plazo para ampliar el horario del examen ya venció.');
        }
    }
}
