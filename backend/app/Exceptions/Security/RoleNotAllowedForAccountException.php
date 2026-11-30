<?php

namespace App\Exceptions\Security;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El rol no corresponde al tipo de cuenta: una cuenta de docente invitado (código INV) solo puede
 * tener el rol Invitado (la interfaz lo llama «Docente invitado») y no se le puede cambiar; una
 * cuenta con código SIS nunca puede tenerlo. Lo mismo vale para el auxiliar temporal (HU-067), cuya cuenta
 * crea el docente de un examen y no el Administrador.
 */
class RoleNotAllowedForAccountException extends Exception
{
    public static function guestAccount(): self
    {
        return new self('Una cuenta de docente invitado solo puede tener el rol Docente invitado.');
    }

    public static function sisAccount(): self
    {
        return new self('El rol Docente invitado es solo para cuentas de docente invitado, sin código SIS.');
    }

    public static function guestRoleLocked(): self
    {
        return new self('El rol de docente invitado no se puede cambiar.');
    }

    public static function temporaryAccount(): self
    {
        return new self('Una cuenta de auxiliar temporal solo puede tener el rol Auxiliar temporal.');
    }

    public static function notTemporaryAccount(): self
    {
        return new self('El rol Auxiliar temporal es solo para las cuentas que crea el docente de un examen.');
    }

    public static function temporaryRoleLocked(): self
    {
        return new self('El rol de un auxiliar temporal no se puede cambiar.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Los datos proporcionados no son válidos.',
            'errors'  => ['id_rol' => [$this->getMessage()]],
        ], 422);
    }
}
