<?php

namespace App\Services\Exams;

use App\Models\Exam;
use Carbon\Carbon;

/** Calcula los hitos temporales de un examen en la zona horaria del campus. */
class ExamTimingService
{
    /** Fin local para comparar intervalos en las consultas PostgreSQL de exámenes. */
    public const EFFECTIVE_END_SQL = 'examen.fecha + examen.hora_inicio + make_interval(mins => '
        . 'coalesce(examen.duracion, 0) + coalesce(examen.minutos_ampliacion, 0))';

    public function startsAt(Exam $exam): Carbon
    {
        return Carbon::createFromFormat(
            '!Y-m-d H:i',
            $exam->fecha->toDateString().' '.substr($exam->hora_inicio, 0, 5),
            config('sciem.zona_horaria')
        );
    }

    public function opensAt(Exam $exam): Carbon
    {
        return $this->startsAt($exam)->subMinutes((int) $exam->minutos_apertura);
    }

    public function endsAt(Exam $exam): Carbon
    {
        return $this->startsAt($exam)->addMinutes((int) $exam->duracion);
    }

    /**
     * Límite del cronómetro de resolución (HU-038): el fin oficial vigente, con la ampliación y sin el margen de
     * cierre automático. La ampliación no suma minutos al cronómetro: el docente decide si lo ajusta.
     */
    public function resolutionLimit(Exam $exam): Carbon
    {
        return $this->effectiveEndsAt($exam);
    }

    public function hasScheduleExtension(Exam $exam): bool
    {
        return $exam->minutos_ampliacion !== null;
    }

    public function effectiveEndsAt(Exam $exam): Carbon
    {
        return $this->endsAt($exam)->addMinutes($exam->minutos_ampliacion ?? 0);
    }

    /** Minutos de ampliación que el docente puede elegir (config `examen_horario.opciones_ampliacion_min`). */
    public function extensionOptions(): array
    {
        return array_values(array_map('intval', config('sciem.examen_horario.opciones_ampliacion_min')));
    }

    public function maxDurationMinutes(): int
    {
        return (int) config('sciem.examen_horario.duracion_maxima_min');
    }

    public function finishesAutomaticallyAt(Exam $exam): Carbon
    {
        // Los exámenes que quedaron sin iniciar conservan el plazo de recuperación.
        if ($exam->estado !== Exam::EN_CURSO) {
            return $this->endsAt($exam)->addMinutes((int) config('sciem.examen_horario.plazo_recuperacion_min'));
        }

        return $this->effectiveEndsAt($exam)
            ->addMinutes((int) config('sciem.examen_horario.margen_cierre_automatico_min'));
    }

    public function hasEnded(Exam $exam, ?Carbon $now = null): bool
    {
        $now = $now ?? Carbon::now(config('sciem.zona_horaria'));

        return $now->greaterThanOrEqualTo($this->endsAt($exam));
    }
}
