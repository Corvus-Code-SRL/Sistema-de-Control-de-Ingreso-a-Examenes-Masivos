<?php

namespace App\Http\Resources\Exams;

/**
 * Horario oficial para el docente. Suma lo que muestra la pantalla de finalización (materia, carrera y números
 * de grupo, sin nómina) y distingue al creador, que administra el cierre, de un colaborador.
 */
class TeacherExamScheduleResource extends ExamScheduleResource
{
    public function toArray($request): array
    {
        $viewerId = (string) optional($request->user())->id_usuario;

        return parent::toArray($request) + [
            'es_creador' => (string) $this->resource->id_usuario_docente === $viewerId,
            'hora_inicio' => $this->formatTime($this->resource->hora_inicio),
            'hora_fin' => $this->formatTime($this->resource->hora_fin),
            'duracion' => $this->resource->duracion,
            'materia' => $this->whenLoaded('subject', fn () => ['nombre' => $this->resource->subject->nombre]),
            'carrera' => $this->whenLoaded('career', fn () => ['nombre' => $this->resource->career->nombre]),
            'grupos' => $this->whenLoaded('groups', fn () => $this->resource->groups
                ->map(fn ($group) => ['id_grupo' => $group->id_grupo, 'num_grupo' => $group->num_grupo])
                ->values()),
        ];
    }
}
