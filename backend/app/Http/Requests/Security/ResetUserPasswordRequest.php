<?php

namespace App\Http\Requests\Security;

use Illuminate\Auth\Access\AuthorizationException;

/** Restablecer la contraseña de una cuenta: solo un Administrador. */
class ResetUserPasswordRequest extends AdministratorRequest
{
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un Administrador puede restablecer contraseñas.');
    }
}
