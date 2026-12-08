<?php

namespace App\Http\Requests\Security;

use Illuminate\Auth\Access\AuthorizationException;

/** Habilitar o deshabilitar una cuenta: solo un Administrador. */
class UserStatusRequest extends AdministratorRequest
{
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un Administrador puede habilitar o deshabilitar cuentas.');
    }
}
