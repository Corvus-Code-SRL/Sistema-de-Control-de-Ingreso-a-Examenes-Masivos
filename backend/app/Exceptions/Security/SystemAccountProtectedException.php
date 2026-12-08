<?php

namespace App\Exceptions\Security;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Se intenta cambiar el rol, el estado o la contraseña de una cuenta de sistema.
 *
 * Esas cuentas firman la bitácora de las automatizaciones: su rol, su estado y su contraseña no se modifican nunca.
 */
class SystemAccountProtectedException extends Exception
{
    public static function role(): self
    {
        return new self('La cuenta de sistema no admite cambios de rol.');
    }

    public static function status(): self
    {
        return new self('La cuenta de sistema no puede habilitarse ni deshabilitarse.');
    }

    public static function password(): self
    {
        return new self('La cuenta de sistema no admite cambios de contraseña.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 403);
    }
}
