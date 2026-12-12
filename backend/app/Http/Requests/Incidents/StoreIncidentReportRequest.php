<?php

namespace App\Http\Requests\Incidents;

use App\Models\IncidentType;
use App\Models\Role;
use App\Services\Security\UserRoleService;
use App\Support\FaultTypeContext;
use App\Support\Uploads\PhotoLimit;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Reporte de una falta con hasta tres archivos de evidencia (JPG, PNG o PDF). `evidencias[]` es la lista;
 * `evidencia`, el campo de un solo archivo, se sigue aceptando y cuenta para el mismo tope.
 * `mimes` mira el contenido real del archivo, no su extensión.
 */
class StoreIncidentReportRequest extends FormRequest
{
    public const FORMAT_MESSAGE = 'Formato no permitido. Use JPG, PNG o PDF.';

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
            'evidencia' => ['bail', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:' . PhotoLimit::kilobytes()],
            'evidencias' => ['bail', 'nullable', 'array', 'max:' . $this->maxFiles()],
            'evidencias.*' => ['bail', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:' . PhotoLimit::kilobytes()],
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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->has('evidencias') && count($this->evidenceFiles()) > $this->maxFiles()) {
                $validator->errors()->add('evidencias', $this->countMessage());
            }
        });
    }

    /** @return UploadedFile[] en el orden en que se guardan y se muestran */
    public function evidenceFiles(): array
    {
        $single = $this->file('evidencia');
        $list = $this->file('evidencias');

        return array_values(array_filter(
            array_merge([$single], is_array($list) ? $list : []),
            fn ($file) => $file instanceof UploadedFile
        ));
    }

    public function messages(): array
    {
        $tooHeavy = 'El archivo supera ' . PhotoLimit::label() . '.';

        return [
            'id_tipo_falta.required' => 'Elija el tipo de falta.',
            'id_tipo_falta.exists' => 'El tipo de falta seleccionado no existe.',
            'descripcion.required' => 'Describa lo ocurrido (mínimo 10 caracteres).',
            'descripcion.min' => 'Describa lo ocurrido (mínimo 10 caracteres).',
            'descripcion.max' => 'La descripción no debe superar los 500 caracteres.',
            'evidencia.file' => self::FORMAT_MESSAGE,
            'evidencia.mimes' => self::FORMAT_MESSAGE,
            'evidencia.max' => $tooHeavy,
            'evidencia.uploaded' => $tooHeavy,
            'evidencias.array' => self::FORMAT_MESSAGE,
            'evidencias.max' => $this->countMessage(),
            'evidencias.*.file' => self::FORMAT_MESSAGE,
            'evidencias.*.mimes' => self::FORMAT_MESSAGE,
            'evidencias.*.max' => $tooHeavy,
            'evidencias.*.uploaded' => $tooHeavy,
        ];
    }

    private function maxFiles(): int
    {
        return (int) config('sciem.uploads.max_report_files');
    }

    private function countMessage(): string
    {
        return 'Puede adjuntar hasta ' . $this->maxFiles() . ' archivos.';
    }
}
