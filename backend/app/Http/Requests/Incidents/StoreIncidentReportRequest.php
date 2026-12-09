<?php

namespace App\Http\Requests\Incidents;

use App\Models\IncidentType;
use App\Models\Role;
use App\Services\Security\UserRoleService;
use App\Support\FaultTypeContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreIncidentReportRequest extends FormRequest
{
    public function authorize(UserRoleService $roles): bool
    {
        return $roles->hasAnyActiveRole(
            $this->user()->id_usuario,
            array_merge($roles->rolesFor('incidents'), Role::ENTRY_ASSISTANTS)
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'examen' => $this->route('examen'),
            'intento' => $this->route('intento'),
            'descripcion' => is_string($this->input('descripcion'))
                ? trim($this->input('descripcion'))
                : $this->input('descripcion'),
        ]);
    }

    /** Momento del reporte: decide qué tipos de falta se aceptan. */
    protected function faultContext(): string
    {
        return FaultTypeContext::ENTRY;
    }

    public function rules(): array
    {
        return [
            'examen' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'intento' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'id_tipo_falta' => [
                'bail', 'required', 'integer', 'min:1', 'max:2147483647', 'exists:tipo_falta,id_falta',
                function (string $attribute, $value, Closure $fail): void {
                    if (! IncidentType::query()->availableIn($this->faultContext())->whereKey($value)->exists()) {
                        $fail('El tipo de falta seleccionado no está disponible para este reporte.');
                    }
                },
            ],
            'descripcion' => ['required', 'string', 'min:10', 'max:500'],
            'evidencia' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'id_estudiante' => ['prohibited'],
            'id_examen' => ['prohibited'],
            'id_intento' => ['prohibited'],
            'id_usuario_reportante' => ['prohibited'],
            'id_usuario_revisor' => ['prohibited'],
            'estado' => ['prohibited'],
            'evidencia_url' => ['prohibited'],
            'evidencia_public_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_tipo_falta.required' => 'Elija el tipo de falta.',
            'id_tipo_falta.exists' => 'El tipo de falta seleccionado no existe.',
            'descripcion.required' => 'Describa lo ocurrido (mínimo 10 caracteres).',
            'descripcion.min' => 'Describa lo ocurrido (mínimo 10 caracteres).',
            'descripcion.max' => 'La descripción no debe superar los 500 caracteres.',
            'evidencia.file' => 'Formato o tamaño no permitido. Use jpg, png o pdf de hasta 5 MB.',
            'evidencia.mimes' => 'Formato o tamaño no permitido. Use jpg, png o pdf de hasta 5 MB.',
            'evidencia.max' => 'Formato o tamaño no permitido. Use jpg, png o pdf de hasta 5 MB.',
        ];
    }
}
