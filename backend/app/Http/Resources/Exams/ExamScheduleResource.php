<?php

namespace App\Http\Resources\Exams;

use App\Models\Exam;
use App\Services\Exams\ExamTimingService;
use Illuminate\Http\Resources\Json\JsonResource;

/** Proyecta los hitos oficiales sin cargar la nómina ni los datos de asistencia. */
class ExamScheduleResource extends JsonResource
{
    public function toArray($request): array
    {
        $exam = $this->resource;
        $timing = app(ExamTimingService::class);
        $scheduledStart = $exam->fecha && $exam->hora_inicio ? $timing->startsAt($exam) : null;
        $hasScheduledEnd = $scheduledStart !== null && $exam->duracion !== null;
        $extended = $timing->hasScheduleExtension($exam);
        $scheduledEnd = $hasScheduledEnd ? $timing->endsAt($exam) : null;
        $effectiveEnd = $hasScheduledEnd ? $timing->effectiveEndsAt($exam) : null;
        $closureType = null;
        if ($exam->estado === Exam::FINALIZADO && ($exam->fin_real_en !== null || $exam->fin_automatico)) {
            $closureType = $exam->fin_automatico ? 'AUTOMATICO' : 'MANUAL';
        }

        return [
            'id_examen' => $exam->id_examen,
            'nombre_examen' => $exam->nombre_examen,
            'fecha' => $exam->fecha?->format('Y-m-d'),
            'estado' => $exam->estado,
            'inicio_programado' => $scheduledStart?->toIso8601String(),
            'fin_programado_en' => $scheduledEnd?->toIso8601String(),
            'fin_efectivo_en' => $effectiveEnd?->toIso8601String(),
            'horario_ampliado' => $extended,
            'minutos_ampliacion' => $exam->minutos_ampliacion,
            'ampliado_en' => $exam->ampliado_en?->toIso8601String(),
            'opciones_ampliacion' => $hasScheduledEnd && $exam->estado === Exam::EN_CURSO && ! $extended
                ? $timing->extensionOptions()
                : [],
            'fin_vigente_en' => $extended ? $effectiveEnd?->toIso8601String() : null,
            'plazo_cierre_automatico_en' => $hasScheduledEnd && $exam->estado === Exam::EN_CURSO
                ? $timing->finishesAutomaticallyAt($exam)->toIso8601String()
                : null,
            'hora_servidor_en' => now()->toIso8601String(),
            'fin_real_en' => $exam->fin_real_en?->toIso8601String(),
            'fin_automatico' => (bool) $exam->fin_automatico,
            'tipo_cierre' => $closureType,
        ];
    }

    /** PostgreSQL devuelve time como HH:MM:SS; el cliente trabaja con HH:MM. */
    protected function formatTime(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
