<?php

namespace App\Exceptions\Security;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Restablecer la contraseña de una cuenta no es posible por la regla de la cuenta o su estado.
 *
 * Responde 403 (se intenta sobre la propia cuenta) o 409 (el estado o el tipo de la cuenta lo impide).
 */
class PasswordResetException extends Exception
{
    private int $status;

    private function __construct(string $message, int $status)
    {
        parent::__construct($message);

        $this->status = $status;
    }

    public static function ownAccount(): self
    {
        return new self(
            'No puede restablecer la contraseña de su propia cuenta. Pídalo a otro administrador.',
            403
        );
    }

    public static function temporaryAccount(): self
    {
        return new self(
            'La contraseña de un auxiliar temporal la regenera el docente desde su examen.',
            409
        );
    }

    public static function disabledAccount(): self
    {
        return new self('La cuenta está deshabilitada. Habilítela antes de restablecer su contraseña.', 409);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
