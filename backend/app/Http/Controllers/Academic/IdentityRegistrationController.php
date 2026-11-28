<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ShowIdentityRegistrationRequest;
use App\Http\Requests\Academic\StoreIdentityRegistrationRequest;
use App\Services\Academic\IdentityRegistrationService;
use App\Support\ApiResponse;
use App\Support\Identity\InvalidFacePhotoException;
use App\Support\Storage\IdentityPhotoStorage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Registro de identidad del estudiante desde su enlace personal (HU-069). Rutas públicas.
 *
 * Solo el propio enlace, ya usado y con mostrar_registro_enviado encendido, devuelve el CI y la miniatura
 * (CA-11). Ninguna otra respuesta los devuelve.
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

    /** Miniatura del registro enviado, solo si se muestra el registro enviado (CA-11). 404 en otro caso. */
    public function photo(ShowIdentityRegistrationRequest $request): StreamedResponse
    {
        return Storage::disk(IdentityPhotoStorage::DISK)->response(
            $this->registration->thumbnailPath($request->token()),
            'foto.jpg',
            ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline']
        );
    }
}
