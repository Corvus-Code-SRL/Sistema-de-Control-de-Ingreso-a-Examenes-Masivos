<?php

namespace App\Http\Controllers\EntryControl;

use App\Http\Controllers\Controller;
use App\Http\Requests\EntryControl\SearchStudentRequest;
use App\Http\Requests\EntryControl\VerifyStudentRequest;
use App\Http\Resources\EntryControl\StudentVerificationResource;
use App\Services\EntryControl\EntryAttemptService;
use App\Services\EntryControl\IdentificationService;
use App\Services\EntryControl\VerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Expone la búsqueda y verificación de estudiantes durante el control de ingreso.
 */
class StudentVerificationController extends Controller
{
    public function search(
        SearchStudentRequest $request,
        $examen,
        IdentificationService $identification
    ): JsonResponse {
        $input = $request->validated();

        return ApiResponse::success(isset($input['nombre'])
            ? $identification->searchByName((int) $examen, $request->user(), $input['nombre'])
            : $identification->searchBySisPrefix((int) $examen, $request->user(), $input['sis']));
    }

    public function verify(
        VerifyStudentRequest $request,
        $examen,
        VerificationService $verification,
        EntryAttemptService $attempts
    ): JsonResponse {
        $input = $request->validated();
        $verdict = $verification->verify((int) $examen, $input, $request->user());
        $attempt = $attempts->recordDenied((int) $examen, $input, $request->user(), $verdict);
        $verdict = array_merge($verdict, $attempt ?? []);

        return ApiResponse::success(new StudentVerificationResource($verdict));
    }
}
