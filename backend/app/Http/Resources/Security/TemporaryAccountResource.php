<?php

namespace App\Http\Resources\Security;

use App\Services\Security\TemporaryAssistantLifetime;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo que el Administrador ve de una cuenta de auxiliar temporal (HU-067): solo lectura, con su examen y su
 * vencimiento. Nunca incluye la contraseña, el CI ni el teléfono.
 */
class TemporaryAccountResource extends JsonResource
{
    public function toArray($request): array
    {
        $lifetime = app(TemporaryAssistantLifetime::class);
        $examDate = $this->exam->fecha->toDateString();
        $labels = (array) config('sciem.auxiliar_temporal.etiquetas_motivo_fin');

        return [
            'id_examen' => (int) $this->id_examen,
            'nombre_examen' => $this->exam->nombre_examen,
            'vence_en' => $lifetime->expiresAt($examDate)->toIso8601String(),
            'estado' => $lifetime->stateOf($this->resource, $examDate),
            'motivo_fin_etiqueta' => $this->motivo_fin === null ? null : ($labels[$this->motivo_fin] ?? null),
        ];
    }
}
