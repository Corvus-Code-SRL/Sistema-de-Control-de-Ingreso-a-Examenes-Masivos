<?php

namespace App\Rules;

use App\Support\Identity\CiNumber;
use Illuminate\Contracts\Validation\Rule;

/**
 * Formato del CI: la única regla de validación, la misma que usa la huella (CiNumber).
 * El mensaje es siempre el mismo; el mínimo de dígitos no se exige, porque el registro no lo hace.
 */
class ValidCi implements Rule
{
    public const MESSAGE = 'El CI no tiene un formato válido. Ejemplos: 7894561 o 7894561-1B.';

    public function passes($attribute, $value): bool
    {
        return is_string($value) && CiNumber::tryFromString($value) !== null;
    }

    public function message(): string
    {
        return self::MESSAGE;
    }
}
