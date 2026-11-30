<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ShowIdentityRegistrationRequest;
use App\Http\Requests\Academic\StoreIdentityRegistrationRequest;
use App\Services\Academic\IdentityRegistrationService;
use App\Support\ApiResponse;
use App\Support\Identity\InvalidFacePhotoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Registro de identidad del estudiante desde su enlace personal (HU-069). Rutas públicas.
 *
 * Ninguna respuesta devuelve el CI, su huella ni la foto: el CI se guarda para verificarlo, no para mostrarlo
 * (RNF-08). Un enlace usado solo informa que el registro ya se envió (CA-11).
 */
class IdentityRegistrationController extends Controller
{
    private IdentityRegistrationService $registration;

    public function __construct(IdentityRegistrationService $registration)
    {
        $this->registration = $registration;
    }

    public function show(ShowIdentityRegistrationRequest $request): JsonResponse
    {
        return ApiResponse::success($this->registration->show($request->token()));
    }

    public function store(StoreIdentityRegistrationRequest $request): JsonResponse
    {
        try {
            $result = $this->registration->register($request->token(), $request->ci(), $request->photoPath());
        } catch (InvalidFacePhotoException $exception) {
            throw ValidationException::withMessages(['foto' => [$exception->getMessage()]]);
        }

        return $result === IdentityRegistrationService::REGISTERED
            ? ApiResponse::created(['estado' => $result], 'Registro recibido.')
            : ApiResponse::success(['estado' => $result], 'Registro ya completado.');
    }
}
