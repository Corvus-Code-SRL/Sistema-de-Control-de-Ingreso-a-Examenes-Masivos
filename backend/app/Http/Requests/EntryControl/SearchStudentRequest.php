<?php

namespace App\Http\Requests\EntryControl;

use Illuminate\Foundation\Http\FormRequest;

/** Sugerencias del control de ingreso (HU-032): por nombre o por prefijo del código SIS. El CI no se busca. */
class SearchStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required_without:sis', 'prohibits:sis', 'string', 'min:2', 'max:80'],
            'sis' => ['required_without:nombre', 'prohibits:nombre', 'string', 'regex:/^[0-9]{3,9}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'sis.regex' => 'Ingrese entre 3 y 9 dígitos del código SIS.',
            'nombre.required_without' => 'Ingrese un nombre o un SIS.',
            'sis.required_without' => 'Ingrese un nombre o un SIS.',
            'nombre.prohibits' => 'Busque por nombre o SIS, uno a la vez.',
            'sis.prohibits' => 'Busque por nombre o SIS, uno a la vez.',
        ];
    }
}
