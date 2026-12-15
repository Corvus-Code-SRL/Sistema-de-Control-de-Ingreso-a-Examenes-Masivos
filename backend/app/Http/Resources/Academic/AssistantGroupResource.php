<?php

namespace App\Http\Resources\Academic;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un grupo del Auxiliar con su par materia-carrera, con la misma forma que el detalle del grupo.
 *
 * Reutiliza GroupResource: la lista no expone CI, contacto ni foto de nadie.
 */
class AssistantGroupResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'grupo' => new GroupResource($this->resource['group']),
            'materia' => new SubjectCareerResource($this->resource['pair']),
        ];
    }
}
