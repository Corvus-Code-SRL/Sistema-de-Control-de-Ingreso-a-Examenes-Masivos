<?php

namespace App\Http\Requests\Exams;

/**
 * Datos de un auxiliar temporal nuevo (HU-067). Nombres, apellidos y CI son obligatorios; el teléfono, opcional.
 *
 * Que el ambiente sea del examen, o que no haga falta elegirlo, lo decide TemporaryAssistantService.
 */
class StoreTemporaryAssistantRequest extends TemporaryAssistantRequest
{
    private const MAX_ID = 2147483647;

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['nombre', 'apellidos', 'ci', 'telefono'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) ? trim($value) : $value;
        }

        if ($clean['telefono'] === '') {
            $clean['telefono'] = null;
        }

        $this->merge($clean);
    }

    public function rules(): array
    {
        $config = config('sciem.auxiliar_temporal');

        return [
            'nombre' => [
                'bail', 'required', 'string', 'max:' . $config['maximo_nombre'], 'regex:' . $config['patron_nombre'],
            ],
            'apellidos' => [
                'bail', 'required', 'string', 'max:' . $config['maximo_apellidos'], 'regex:' . $config['patron_nombre'],
            ],
            'ci' => ['bail', 'required', 'string', 'regex:' . $config['patron_ci']],
            'telefono' => ['nullable', 'string', 'regex:' . $config['patron_telefono']],
            'id_ambiente' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_ID],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Ingrese los nombres.',
            'nombre.max' => 'Los nombres no pueden superar los :max caracteres.',
            'nombre.regex' => 'Los nombres solo pueden contener letras, espacios, punto, guion y apóstrofo.',
            'apellidos.required' => 'Ingrese los apellidos.',
            'apellidos.max' => 'Los apellidos no pueden superar los :max caracteres.',
            'apellidos.regex' => 'Los apellidos solo pueden contener letras, espacios, punto, guion y apóstrofo.',
            'ci.required' => 'Ingrese el CI.',
            'ci.regex' => 'El CI no tiene un formato válido.',
            'telefono.regex' => 'El teléfono no tiene un formato válido.',
            'id_ambiente.integer' => 'El ambiente seleccionado no es válido.',
            'id_ambiente.min' => 'El ambiente seleccionado no es válido.',
            'id_ambiente.max' => 'El ambiente seleccionado no es válido.',
        ];
    }
}
