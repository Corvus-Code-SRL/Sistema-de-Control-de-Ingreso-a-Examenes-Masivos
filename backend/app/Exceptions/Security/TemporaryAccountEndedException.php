<?php

namespace App\Exceptions\Security;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La cuenta de un auxiliar temporal ya no está vigente: venció al terminar el día de su examen, el docente la
 * desactivó o el examen se canceló (HU-067).
 */
class TemporaryAccountEndedException extends Exception
{
    public const REASON = 'cuenta_temporal_vencida';

    protected $message = 'Esta cuenta temporal ya no está vigente.';

    public function render(Request $request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'motivo' => self::REASON], 403);
    }
}
