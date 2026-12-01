<?php

namespace App\Services\EntryControl;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Único lugar que lee la huella del CI registrado de un estudiante (RNF-08).
 *
 * La huella sale primero de identidad_estudiante del período vigente (registro por enlace, HU-069) y, si el
 * estudiante no se registró en ese período, de estudiante.ci_hmac. Una huella de identidad nunca se mezcla con la
 * de estudiante: si existe la del período, la otra se ignora. Nunca se devuelve el CI ni se descifra nada.
 */
class StudentCiRegistry
{
    /** Huella del CI registrado, o null si el estudiante todavía no tiene CI. */
    public function fingerprintOf(int $studentId): ?string
    {
        return $this->fingerprintsOf([$studentId])[$studentId] ?? null;
    }

    /**
     * Huellas de varios estudiantes en una sola consulta. Los que no tienen CI registrado no aparecen.
     *
     * @param array<int, int> $studentIds
     * @return array<int, string> huella por id de estudiante
     */
    public function fingerprintsOf(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $fingerprints = [];
        $rows = DB::table('estudiante as e')
            ->leftJoin('identidad_estudiante as i', function (JoinClause $join): void {
                $join->on('i.id_estudiante', '=', 'e.id_estudiante')
                    ->whereIn('i.id_gestion_periodo', $this->currentPeriodId());
            })
            ->whereIn('e.id_estudiante', $studentIds)
            ->whereRaw('coalesce(i.ci_hmac, e.ci_hmac) is not null')
            ->selectRaw('e.id_estudiante, coalesce(i.ci_hmac, e.ci_hmac) as ci_hmac')
            ->get();

        foreach ($rows as $row) {
            $fingerprints[(int) $row->id_estudiante] = (string) $row->ci_hmac;
        }

        return $fingerprints;
    }

    /**
     * Estudiantes cuyo CI registrado tiene esa huella (puede haber más de uno: la huella no es única).
     *
     * @return array<int, int>
     */
    public function studentIdsByFingerprint(string $fingerprint): array
    {
        $fromIdentity = $this->currentPeriodIdentities()->where('ci_hmac', $fingerprint)->pluck('id_estudiante');
        $fromStudent = $this->legacyIdentities()
            ->where('ci_hmac', $fingerprint)
            ->whereNotIn('id_estudiante', $this->currentPeriodIdentities()->select('id_estudiante'))
            ->pluck('id_estudiante');

        return $fromIdentity->merge($fromStudent)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** Huellas de estudiante.ci_hmac (estudiantes con CI de antes del registro por enlace). */
    private function legacyIdentities(): Builder
    {
        return DB::table('estudiante')
            ->select(['id_estudiante', 'ci_hmac'])
            ->whereNotNull('ci_hmac');
    }

    /** Huellas registradas por enlace en el período vigente. */
    private function currentPeriodIdentities(): Builder
    {
        return DB::table('identidad_estudiante')
            ->select(['id_estudiante', 'ci_hmac'])
            ->whereIn('id_gestion_periodo', $this->currentPeriodId());
    }

    /** Subconsulta con el período vigente (a lo sumo uno). */
    private function currentPeriodId(): Builder
    {
        return DB::table('gestion_periodo')->select('id_gestion_periodo')->where('vigente', true);
    }
}
