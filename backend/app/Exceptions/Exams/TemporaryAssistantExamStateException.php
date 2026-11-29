<?php

namespace App\Exceptions\Exams;

use App\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Un examen Finalizado o Cancelado ya no admite auxiliares temporales nuevos ni cambios en los existentes. */
class TemporaryAssistantExamStateException extends Exception
{
    protected $message = 'El examen ya terminó. No se pueden crear ni modificar auxiliares temporales.';

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 409);
    }
}
