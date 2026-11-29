<?php

namespace App\Exceptions\Exams;

use App\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** El usuario indicado no es un auxiliar temporal de este examen. */
class TemporaryAssistantNotFoundException extends Exception
{
    protected $message = 'El auxiliar temporal no pertenece a este examen.';

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), 404);
    }
}
