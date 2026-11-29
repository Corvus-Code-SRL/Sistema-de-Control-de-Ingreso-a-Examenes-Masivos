<?php

namespace App\Exceptions\Exams;

use App\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** La cuenta ya venció o se desactivó: no se regenera su contraseña ni se vuelve a desactivar. */
class TemporaryAssistantEndedException extends Exception
{
    protected $message = 'Este auxiliar temporal ya no está vigente: su cuenta no admite más cambios.';

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 409);
    }
}
