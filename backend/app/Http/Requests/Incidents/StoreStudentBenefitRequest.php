<?php

namespace App\Http\Requests\Incidents;

use App\Models\Role;
use App\Services\Security\UserRoleService;
use Illuminate\Foundation\Http\FormRequest;

/** Registra el beneficio de un estudiante; examen y estudiante proceden de la ruta y no hay más datos. */
class StoreStudentBenefitRequest extends FormRequest
{
    public function authorize(UserRoleService $roles): bool
    {
        return $roles->hasAnyActiveRole(
            $this->user()?->id_usuario,
            array_merge($roles->rolesFor('incidents'), Role::ENTRY_ASSISTANTS)
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'examen' => $this->route('examen'),
            'estudiante' => $this->route('estudiante'),
        ]);
    }

    public function rules(): array
    {
        return [
            'examen' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'estudiante' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }
}
