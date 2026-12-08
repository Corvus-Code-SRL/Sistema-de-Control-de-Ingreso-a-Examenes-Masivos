<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Http\Requests\Security\ResetUserPasswordRequest;
use App\Http\Resources\Security\ResetPasswordResource;
use App\Models\User;
use App\Services\Security\PasswordResetService;
use App\Support\ApiResponse;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Restablecer la contraseña de una cuenta. */
class UserPasswordController extends Controller
{
    private PasswordResetService $passwords;

    private CurrentUser $currentUser;

    public function __construct(PasswordResetService $passwords, CurrentUser $currentUser)
    {
        $this->passwords = $passwords;
        $this->currentUser = $currentUser;
    }

    /** POST /api/usuarios/{user}/restablecer-contrasenia */
    public function reset(ResetUserPasswordRequest $request, User $user): JsonResponse
    {
        $result = $this->passwords->reset($user, $this->currentUser->id());

        return ApiResponse::success(
            new ResetPasswordResource($result),
            'Contraseña restablecida. Entréguela a la persona: deberá cambiarla al ingresar.'
        );
    }
}
