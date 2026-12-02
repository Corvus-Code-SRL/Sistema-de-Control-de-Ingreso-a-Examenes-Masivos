<?php

namespace App\Exceptions\Academic;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Ningún período académico está vigente (gestion_periodo.vigente).
 *
 * Responde 409 con un mensaje para el usuario y el motivo estable `sin_periodo_vigente`, que el frontend usa
 * para avisar sin ofrecer reintentar. No crea grupos ni exámenes sin período. Para fijar uno:
 * docs/database/periodo-vigente.md.
 */
class ActivePeriodNotConfiguredException extends RuntimeException
{
    public const REASON = 'sin_periodo_vigente';

    protected $message = 'No hay un período académico vigente. '
        . 'Contacte al administrador del sistema para que lo configure.';

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 409, ['motivo' => self::REASON]);
    }
}
