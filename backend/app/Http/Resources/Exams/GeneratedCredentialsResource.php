<?php

namespace App\Http\Resources\Exams;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Credenciales de un auxiliar temporal recién creado o con la contraseña regenerada (HU-067).
 *
 * Es el único lugar de la API donde viaja la contraseña, y solo en esta respuesta: no se guarda en claro ni se
 * puede volver a consultar.
 */
class GeneratedCredentialsResource extends JsonResource
{
    public function toArray($request): array
    {
        $user = $this->resource['usuario'];
        $profile = $this->resource['perfil'];

        return [
            'id_usuario' => $user->id_usuario,
            'nombre_completo' => $user->nombre_completo,
            'ci' => $profile->ci,
            'cod_sis' => $user->cod_sis,
            'id_ambiente' => $this->resource['id_ambiente'] ?? null,
            'contrasenia' => $this->resource['contrasenia'],
        ];
    }
}
