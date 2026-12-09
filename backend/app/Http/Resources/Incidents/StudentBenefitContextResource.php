<?php

namespace App\Http\Resources\Incidents;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

/** Estudiantes presentes del examen en curso, cada uno con su beneficio (o nulo). */
class StudentBenefitContextResource extends JsonResource
{
    public function toArray($request): array
    {
        $data = (new ExamStudentContextResource($this->resource))->resolve($request);
        $benefits = $this->resource['benefits'];

        $data['estudiantes'] = array_map(function (array $student) use ($benefits) {
            $benefit = $benefits[$student['id_estudiante']] ?? null;
            $student['beneficio'] = $benefit === null ? null : [
                'registrado_en' => Carbon::parse($benefit['registrado_en'])->toIso8601String(),
                'otorgante' => $benefit['otorgante'],
            ];

            return $student;
        }, $data['estudiantes']);

        return $data;
    }
}
