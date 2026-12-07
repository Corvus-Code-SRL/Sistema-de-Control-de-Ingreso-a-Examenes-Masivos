<?php

namespace App\Exceptions\Security;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Habilitar o deshabilitar una cuenta no es posible en su estado actual o por la regla de la cuenta.
 *
 * Responde 409 (el estado de la cuenta lo impide) o 403 (se intenta sobre la propia cuenta).
 */
class AccountStatusException extends Exception
{
    private int $status;

    private function __construct(string $message, int $status)
    {
        parent::__construct($message);

        $this->status = $status;
    }

    public static function ownAccount(): self
    {
        return new self('No puede deshabilitar su propia cuenta. Pídalo a otro administrador.', 403);
    }

    public static function temporaryAccount(): self
    {
        return new self(
            'Las cuentas de auxiliares temporales las gestiona el docente desde su examen.',
            409
        );
    }

    public static function alreadyDisabled(): self
    {
        return new self('La cuenta ya está deshabilitada.', 409);
    }

    public static function alreadyEnabled(): self
    {
        return new self('La cuenta ya está habilitada.', 409);
    }

    public static function lastAdministrator(): self
    {
        return new self('No se puede deshabilitar la última cuenta de Administrador activa.', 409);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
