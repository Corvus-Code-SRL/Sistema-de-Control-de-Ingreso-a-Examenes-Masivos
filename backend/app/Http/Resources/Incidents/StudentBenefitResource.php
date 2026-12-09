<?php

namespace App\Http\Resources\Incidents;

use Illuminate\Http\Resources\Json\JsonResource;

class StudentBenefitResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_beneficio' => (int) $this->id_beneficio,
            'id_examen' => (int) $this->id_examen,
            'id_estudiante' => (int) $this->id_estudiante,
            'registrado_en' => $this->registrado_en->toIso8601String(),
        ];
    }
}
