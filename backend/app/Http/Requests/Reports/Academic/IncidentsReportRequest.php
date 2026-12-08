<?php

namespace App\Http\Requests\Reports\Academic;

use App\Models\Role;
use App\Services\Reports\Academic\IncidentsReportService;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * HU-063: filtros del reporte de incidencias. Solo el Administrador.
 *
 * tipo: id del catálogo tipo_falta o «AJENO» (intentos de ingreso a un examen ajeno sin reporte).
 * estado: estado de revisión del reporte o «NO_REPORTADO».
 */
class IncidentsReportRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->hasAnyActiveRole($currentUser->id(), [Role::ADMINISTRADOR]);
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('No tiene permiso para ver esta sección.');
    }

    public function rules(): array
    {
        return [
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'facultad' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'carrera' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'tipo' => ['nullable', 'string', 'regex:/^(' . IncidentsReportService::ALIEN_TYPE . '|[1-9][0-9]{0,8})$/'],
            'estado' => ['nullable', Rule::in(array_keys(IncidentsReportService::STATE_LABELS))],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'hasta.after_or_equal' => 'La fecha de inicio debe ser anterior a la fecha de fin.',
            'tipo.regex' => 'El tipo de incidencia no es válido.',
            'estado.in' => 'El estado no es válido.',
        ];
    }
}
