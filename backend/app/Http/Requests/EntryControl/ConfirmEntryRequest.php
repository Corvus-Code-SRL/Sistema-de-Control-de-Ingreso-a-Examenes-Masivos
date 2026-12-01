<?php

namespace App\Http\Requests\EntryControl;

use App\Rules\ValidCi;

class ConfirmEntryRequest extends VerifyStudentRequest
{
    public function rules(): array
    {
        return [
            'id_estudiante' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'cod_sis' => ['prohibited'],
            'ci' => ['nullable', 'string', new ValidCi()],
            'id_ambiente' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'confirmar_aviso_ambiente' => ['sometimes', 'boolean'],
        ];
    }
}
