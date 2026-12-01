<?php

namespace App\Http\Resources\Exams;

use App\Models\Exam;
use Illuminate\Http\Resources\Json\JsonResource;

/** Expone solo la información del examen necesaria para la tarjeta de seguimiento. */
class ExamAttendanceExamResource extends JsonResource
{
    public function toArray($request): array
    {
        /** @var Exam $exam */
        $exam = $this->resource;
        $subject = $exam->getRelation('subject');

        return [
            'id_examen' => (int) $exam->id_examen,
            'nombre_examen' => $exam->nombre_examen,
            'materia' => $subject === null ? null : [
                'id_materia' => (int) $subject->id_materia,
                'nombre' => $subject->nombre,
                'codigo' => $subject->codigo,
            ],
            'grupos' => $exam->getRelation('attendanceGroups')->map(static fn (object $group): array => [
                'id_grupo' => (int) $group->id_grupo,
                'num_grupo' => $group->num_grupo,
            ])->all(),
            'ambientes' => $exam->getRelation('attendanceRooms')->map(static fn (object $room): array => [
                'id_ambiente' => (int) $room->id_ambiente,
                'nro_aula' => $room->nro_aula,
            ])->all(),
            'fecha' => $exam->fecha->toDateString(),
            'hora_inicio' => substr($exam->hora_inicio, 0, 5),
            'hora_fin' => $exam->hora_fin === null ? null : substr($exam->hora_fin, 0, 5),
            'estado' => $exam->estado,
            'ingreso_abierto_en' => $exam->ingreso_abierto_en?->toIso8601String(),
        ];
    }
}
