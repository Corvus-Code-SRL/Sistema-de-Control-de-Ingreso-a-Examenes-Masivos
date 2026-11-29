<?php

namespace App\Http\Resources\Exams;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fila de la lista de auxiliares temporales de un examen (HU-067). Nunca incluye la contraseña.
 *
 * El recurso envuelve el arreglo que arma TemporaryAssistantQueryService.
 */
class TemporaryAssistantResource extends JsonResource
{
    public function toArray($request): array
    {
        $profile = $this->resource['perfil'];
        $user = $this->resource['usuario'];
        $labels = (array) config('sciem.auxiliar_temporal.etiquetas_motivo_fin');

        return [
            'id_usuario' => $profile->id_usuario,
            'nombre_completo' => $user->nombre_completo,
            'ci' => $profile->ci,
            'cod_sis' => $user->cod_sis,
            'ambiente' => $this->resource['ambiente'] === null
                ? null
                : new ClassroomResource($this->resource['ambiente']),
            'vence_en' => $this->resource['vence_en']->toIso8601String(),
            'estado' => $this->resource['estado'],
            'motivo_fin' => $profile->motivo_fin,
            'motivo_fin_etiqueta' => $profile->motivo_fin === null ? null : ($labels[$profile->motivo_fin] ?? null),
        ];
    }
}
