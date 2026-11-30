<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Abrir el enlace de registro de identidad (HU-069). Ruta pública: no hay cuenta, el token es el permiso.
 * El token viaja en el cuerpo, no en la URL de la API, para que no quede en los registros de acceso.
 */
class ShowIdentityRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:64'],
        ];
    }

    public function token(): string
    {
        return (string) $this->validated()['token'];
    }
}
