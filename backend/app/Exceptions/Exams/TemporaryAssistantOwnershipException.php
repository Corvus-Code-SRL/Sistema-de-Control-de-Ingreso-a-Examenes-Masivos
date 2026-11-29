<?php

namespace App\Exceptions\Exams;

use App\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Solo el docente que creó el examen crea y modifica sus auxiliares temporales: un docente colaborador (HU-027) no.
 */
class TemporaryAssistantOwnershipException extends Exception
{
    protected $message = 'Solo el docente que creó el examen puede crear y modificar sus auxiliares temporales.';

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 403);
    }
}
