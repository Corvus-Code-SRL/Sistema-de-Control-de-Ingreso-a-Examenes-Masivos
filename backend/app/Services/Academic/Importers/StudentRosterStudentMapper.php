<?php

namespace App\Services\Academic\Importers;

use App\Support\RecordStatus;

final class StudentRosterStudentMapper
{
    /**
     * La huella del CI queda en NULL: la nómina no trae el CI y uno inventado nunca coincidiría
     * con el documento real en la puerta. Lo registra StudentCiService.
     *
     * @return array<string, string|null>
     */
    public function map(StudentRosterRow $row): array
    {
        return [
            'cod_sis' => $row->sisCode(),
            'ci_hmac' => null,
            'nombre' => $row->firstNames(),
            'apellido_paterno' => $row->lastNames(),
            'apellido_materno' => null,
            'correo_institucional' => null,
            'telefono' => null,
            'estado' => RecordStatus::ACTIVE,
        ];
    }
}
