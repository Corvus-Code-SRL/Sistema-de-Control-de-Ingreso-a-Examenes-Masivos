<?php

namespace App\Exceptions\Academic;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * El docente no puede pedir el registro previo para esta nómina (HU-070): no es suya (403), el grupo no
 * está activo o no es del período vigente (422), o no hay a quién enviar (422).
 */
class IdentityLinkRequestException extends RuntimeException
{
    private int $status;

    public function __construct(string $message = 'No tiene permiso sobre esta nómina.', int $status = 403)
    {
        parent::__construct($message);
        $this->status = $status;
    }

    public static function notOwner(): self
    {
        return new self('No tiene permiso sobre esta nómina.', 403);
    }

    public static function unavailable(string $message): self
    {
        return new self($message, 422);
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->status);
    }
}
