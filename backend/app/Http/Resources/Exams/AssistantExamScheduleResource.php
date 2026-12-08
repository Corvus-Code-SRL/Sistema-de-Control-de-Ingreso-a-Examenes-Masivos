<?php

namespace App\Http\Resources\Exams;

use App\Models\Exam;

/**
 * Horario oficial para el auxiliar. Suma lo que muestra «Control del examen» (materia, grupos y horario, sin
 * carrera ni nómina) y, solo mientras el examen está en curso, las marcas del cronómetro (HU-038), de lectura.
 */
class AssistantExamScheduleResource extends ExamScheduleResource
{
    public function toArray($request): array
    {
        $exam = $this->resource;
        $running = $exam->estado === Exam::EN_CURSO;

        return parent::toArray($request) + [
            'hora_inicio' => $this->formatTime($exam->hora_inicio),
            'hora_fin' => $this->formatTime($exam->hora_fin),
            'materia' => $this->whenLoaded('subject', fn () => ['nombre' => $exam->subject->nombre]),
            'grupos' => $this->whenLoaded('groups', fn () => $exam->groups
                ->map(fn ($group) => ['id_grupo' => $group->id_grupo, 'num_grupo' => $group->num_grupo])
                ->values()),
            'cronometro_iniciado_en' => $running ? $exam->cronometro_iniciado_en?->utc()->toIso8601String() : null,
            'cronometro_vence_en' => $running ? $exam->cronometro_vence_en?->utc()->toIso8601String() : null,
        ];
    }
}
