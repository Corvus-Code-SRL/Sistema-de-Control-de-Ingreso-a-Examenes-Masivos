<?php

namespace App\Support\Identity;

use InvalidArgumentException;

/**
 * El CI no cumple el formato de CiNumber. El motivo está en reason(); el mensaje para la
 * persona lo arma quien valida (Form Request), no esta clase.
 */
class InvalidCiException extends InvalidArgumentException
{
    public const EMPTY = 'VACIO';
    public const NUMBER_FORMAT = 'NUMERO_INVALIDO';
    public const COMPLEMENT_FORMAT = 'COMPLEMENTO_INVALIDO';
    public const TOO_LONG = 'DEMASIADO_LARGO';

    private string $reason;

    public function __construct(string $reason)
    {
        parent::__construct("CI inválido: {$reason}");
        $this->reason = $reason;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
