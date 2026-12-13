<?php

namespace App\Http\Requests\Concerns;

/** Descargas de evidencia: `?orden=N` elige el archivo; sin él, el primero. */
trait SelectsEvidence
{
    /** Un valor que no sea un entero da 0, que no corresponde a ningún archivo (404). */
    public function evidenceOrder(): int
    {
        return (int) filter_var($this->query('orden', 1), FILTER_VALIDATE_INT);
    }
}
