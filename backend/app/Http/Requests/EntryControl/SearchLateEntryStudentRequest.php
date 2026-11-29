<?php

namespace App\Http\Requests\EntryControl;

use App\Rules\ValidCi;

/**
 * Búsqueda del ingreso con retraso (HU-037): por nombre, por prefijo de SIS o por CI exacto (nunca por prefijo
 * de CI: solo se guarda su huella).
 */
class SearchLateEntryStudentRequest extends LateEntryManagementRequest
{
    public function rules(): array
    {
        $rules = (new SearchStudentRequest())->rules();

        return [
            'nombre' => array_merge(['required_without_all:sis,ci', 'prohibits:sis,ci'], array_slice($rules['nombre'], 2)),
            'sis' => array_merge(['required_without_all:nombre,ci', 'prohibits:nombre,ci'], array_slice($rules['sis'], 2)),
            'ci' => ['required_without_all:nombre,sis', 'prohibits:nombre,sis', 'string', new ValidCi()],
        ];
    }

    public function messages(): array
    {
        $texts = [];
        foreach (['nombre', 'sis', 'ci'] as $field) {
            $texts[$field . '.required_without_all'] = 'Ingrese un nombre, un SIS o un CI.';
            $texts[$field . '.prohibits'] = 'Busque por nombre, SIS o CI, uno a la vez.';
        }

        return $texts + (new SearchStudentRequest())->messages();
    }
}
