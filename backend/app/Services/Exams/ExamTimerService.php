<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamOwnershipException;
use App\Exceptions\Exams\ExamStateException;
use App\Exceptions\Exams\ExamTimerAdjustmentException;
use App\Exceptions\Exams\ExamTimerLimitException;
use App\Models\Exam;
use App\Services\Security\AuditLogService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Persiste la cuenta de resolución sin alterar el ciclo de vida del examen. */
class ExamTimerService
{
    private ExamTimingService $timing;
    private AuditLogService $auditLog;

    public function __construct(ExamTimingService $timing, AuditLogService $auditLog)
    {
        $this->timing = $timing;
        $this->auditLog = $auditLog;
    }

    public function listInProgress(string $teacherId): Collection
    {
        return Exam::query()
            ->with(['subject:id_materia,nombre', 'career:id_carrera,nombre'])
            ->where('id_usuario_docente', $teacherId)
            ->where('estado', Exam::EN_CURSO)
            ->orderBy('id_examen')
            ->get();
    }

    public function assertOwner(Exam $exam, string $teacherId): void
    {
        if ((string) $exam->id_usuario_docente !== $teacherId) {
            throw new ExamOwnershipException('Solo el docente responsable del examen puede controlar su tiempo');
        }
    }

    /** Inicia el cronómetro con `$minutes` desde ahora; repetir los mismos minutos devuelve el mismo cronómetro. */
    public function start(Exam $exam, string $teacherId, int $minutes): Exam
    {
        return DB::transaction(function () use ($exam, $teacherId, $minutes): Exam {
            $locked = $this->lockInProgress($exam, $teacherId);

            $startedAt = $locked->cronometro_iniciado_en;
            if ($startedAt !== null) {
                if (! $startedAt->copy()->addMinutes($minutes)->equalTo($locked->cronometro_vence_en)) {
                    throw new ExamStateException('El cronómetro ya fue iniciado con otros minutos.');
                }

                return $locked;
            }
            $this->assertHasDuration($locked);

            $now = now('UTC')->setMicrosecond(0);
            $limit = $this->timing->resolutionLimit($locked);
            $endsAt = $now->copy()->addMinutes($minutes);
            if ($now->greaterThanOrEqualTo($limit) || $endsAt->greaterThan($limit)) {
                throw new ExamTimerLimitException();
            }

            $before = $this->auditValues($locked);
            $this->persist($locked, $now, $endsAt);
            $this->auditLog->registrar(
                'INICIAR_CRONOMETRO',
                'examen',
                $before,
                $this->auditValues($locked),
                $teacherId
            );

            return $locked;
        });
    }

    /**
     * Mueve el vencimiento `$delta` minutos (positivos o negativos) sobre lo que hoy tiene guardado el examen: el
     * docente suma o resta tiempo, no escribe el total. Nunca pasa del fin oficial (con su ampliación) ni deja el
     * vencimiento en el pasado, es decir, por debajo del tiempo ya transcurrido.
     */
    public function adjust(Exam $exam, string $teacherId, int $delta): Exam
    {
        return DB::transaction(function () use ($exam, $teacherId, $delta): Exam {
            $locked = $this->lockInProgress($exam, $teacherId);

            if ($locked->cronometro_iniciado_en === null) {
                throw new ExamStateException('Primero debe iniciar el cronómetro.');
            }
            $this->assertHasDuration($locked);

            $now = now('UTC')->setMicrosecond(0);
            $limit = $this->timing->resolutionLimit($locked);
            $endsAt = $locked->cronometro_vence_en->copy()->utc()->addMinutes($delta);

            if ($now->greaterThanOrEqualTo($limit) || $endsAt->greaterThan($limit)) {
                throw ExamTimerAdjustmentException::aboveLimit();
            }
            if ($endsAt->lessThanOrEqualTo($now)) {
                throw ExamTimerAdjustmentException::belowElapsed();
            }

            $before = $this->auditValues($locked);
            $this->persist($locked, $locked->cronometro_iniciado_en->copy()->utc(), $endsAt);
            $this->auditLog->registrar(
                'AJUSTAR_CRONOMETRO',
                'examen',
                $before,
                $this->auditValues($locked) + ['ajuste_minutos' => $delta],
                $teacherId
            );

            return $locked;
        });
    }

    private function lockInProgress(Exam $exam, string $teacherId): Exam
    {
        $locked = Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();
        $this->assertOwner($locked, $teacherId);

        if ($locked->estado !== Exam::EN_CURSO) {
            throw new ExamStateException('Solo puede controlar el tiempo de un examen en curso.');
        }

        return $locked;
    }

    private function assertHasDuration(Exam $exam): void
    {
        if ((int) $exam->duracion <= 0) {
            throw ValidationException::withMessages(['minutos' => 'El examen no tiene una duración válida.']);
        }
    }

    /** Enviar el desfase explícito evita depender de la zona de la conexión PostgreSQL. */
    private function persist(Exam $exam, Carbon $startedAt, Carbon $endsAt): void
    {
        Exam::query()->whereKey($exam->getKey())->update([
            'cronometro_iniciado_en' => $startedAt->toIso8601String(),
            'cronometro_vence_en' => $endsAt->toIso8601String(),
        ]);

        $exam->refresh();
    }

    /** @return array<string, mixed> */
    private function auditValues(Exam $exam): array
    {
        return $exam->only(['id_examen', 'cronometro_iniciado_en', 'cronometro_vence_en']);
    }
}
