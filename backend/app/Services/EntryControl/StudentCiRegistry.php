<?php

namespace App\Services\EntryControl;

use Illuminate\Support\Facades\DB;

/**
 * Único lugar que lee la huella del CI registrado de un estudiante.
 *
 * Hoy sale de estudiante.ci_hmac. Cuando se integre HU-069 (registro de identidad) este servicio debe pasar a
 * leer identidad_estudiante del período vigente; nadie más consulta la huella.
 */
class StudentCiRegistry
{
    /** Huella del CI registrado, o null si el estudiante todavía no tiene CI. */
    public function fingerprintOf(int $studentId): ?string
    {
        $fingerprint = DB::table('estudiante')->where('id_estudiante', $studentId)->value('ci_hmac');

        return $fingerprint === null ? null : (string) $fingerprint;
    }

    /**
     * Estudiantes cuyo CI registrado tiene esa huella (puede haber más de uno: la huella no es única).
     *
     * @return array<int, int>
     */
    public function studentIdsByFingerprint(string $fingerprint): array
    {
        return DB::table('estudiante')
            ->where('ci_hmac', $fingerprint)
            ->orderBy('id_estudiante')
            ->pluck('id_estudiante')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
