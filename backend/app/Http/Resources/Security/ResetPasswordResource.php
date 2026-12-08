<?php

namespace App\Http\Resources\Security;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contraseña temporal de una cuenta recién restablecida.
 *
 * La contraseña viaja solo en esta respuesta: no se guarda en claro ni se puede volver a consultar.
 */
class ResetPasswordResource extends JsonResource
{
    public function toArray($request): array
    {
        $user = $this->resource['usuario'];

        return [
            'id_usuario' => $user->id_usuario,
            'nombre_completo' => $user->nombre_completo,
            'cod_sis' => $user->cod_sis,
            'contrasenia' => $this->resource['contrasenia'],
        ];
    }
}
