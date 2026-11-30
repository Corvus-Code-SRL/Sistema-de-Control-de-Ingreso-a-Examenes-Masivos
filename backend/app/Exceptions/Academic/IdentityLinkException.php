<?php

namespace App\Exceptions\Academic;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * El enlace de registro de identidad no sirve (HU-069). Nunca dice de quién era.
 *
 * - NOT_FOUND (404): no existe, está mal escrito o nunca se envió. El frontend lleva al login (CA-2).
 * - EXPIRED (410): venció o fue reemplazado por uno nuevo (CA-3, CA-17).
 */
class IdentityLinkException extends RuntimeException
{
    public const NOT_FOUND = 'NO_ENCONTRADO';
    public const EXPIRED = 'VENCIDO';

    private string $reason;

    public function __construct(string $reason = self::NOT_FOUND)
    {
        parent::__construct($reason === self::EXPIRED ? 'El enlace ya venció.' : 'El enlace no es válido.');
        $this->reason = $reason;
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND);
    }

    public static function expired(): self
    {
        return new self(self::EXPIRED);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error(
            $this->getMessage(),
            $this->reason === self::EXPIRED ? 410 : 404,
            ['estado' => $this->reason]
        );
    }
}
