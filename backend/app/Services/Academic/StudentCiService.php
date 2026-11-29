<?php

namespace App\Services\Academic;

use App\Models\Student;
use App\Rules\ValidCi;
use App\Support\Identity\CiFingerprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Captura el CI de un estudiante creado desde una nómina.
 *
 * Los estudiantes de nómina nacen sin CI (ci_hmac = NULL). Este es el punto de extensión para el registro del CI:
 * guarda solo su huella, nunca el texto. La huella no es única: si dos estudiantes registran el mismo CI se
 * revisa, no se rechaza (decisión 1.9 del líder).
 */
class StudentCiService
{
    private CiFingerprint $fingerprint;

    public function __construct(CiFingerprint $fingerprint)
    {
        $this->fingerprint = $fingerprint;
    }

    public function captureCi(Student $student, string $ci): Student
    {
        $fingerprint = $this->fingerprint->ofText($ci);

        if ($fingerprint === null) {
            throw ValidationException::withMessages(['ci' => [ValidCi::MESSAGE]]);
        }

        if ($student->ci_hmac === $fingerprint) {
            return $student;
        }

        if ($student->ci_hmac !== null) {
            throw ValidationException::withMessages([
                'ci' => ['El estudiante ya tiene un CI registrado distinto.'],
            ]);
        }

        DB::transaction(function () use ($student, $fingerprint): void {
            $student->ci_hmac = $fingerprint;
            $student->save();
        });

        return $student;
    }
}
