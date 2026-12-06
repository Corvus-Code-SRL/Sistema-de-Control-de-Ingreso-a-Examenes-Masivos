<?php

namespace Database\Seeders\Demo;

use InvalidArgumentException;

/**
 * Volúmenes del poblado demo. Los casos fijos (cuentas demo, exámenes de hoy, Central de riesgo) existen en
 * los tres perfiles; el perfil solo cambia la cantidad de relleno.
 */
final class DemoProfile
{
    public const DEFAULT = 'mediano';

    private const PROFILES = [
        'pequeno' => ['students' => 60, 'teachers' => 8, 'assistants' => 3, 'groups' => 8, 'exams' => 16],
        'mediano' => ['students' => 300, 'teachers' => 30, 'assistants' => 10, 'groups' => 40, 'exams' => 80],
        'grande' => ['students' => 1500, 'teachers' => 120, 'assistants' => 40, 'groups' => 200, 'exams' => 400],
    ];

    public string $name;
    public int $students;
    public int $teachers;
    public int $assistants;
    public int $groups;
    public int $exams;

    public function __construct(string $name)
    {
        $key = str_replace('ñ', 'n', strtolower($name));

        if (! isset(self::PROFILES[$key])) {
            throw new InvalidArgumentException(
                "Perfil «{$name}» desconocido. Use pequeño, mediano o grande."
            );
        }

        $this->name = $key;

        foreach (self::PROFILES[$key] as $field => $value) {
            $this->{$field} = $value;
        }
    }

    /** Exámenes del pasado (finalizados) que quedan después de los casos fijos. */
    public function pastExams(): int
    {
        return max(6, $this->exams - $this->scheduledExams() - $this->cancelledExams() - 4);
    }

    public function scheduledExams(): int
    {
        return max(4, intdiv($this->exams, 4));
    }

    public function cancelledExams(): int
    {
        return max(2, intdiv($this->exams, 20));
    }
}
