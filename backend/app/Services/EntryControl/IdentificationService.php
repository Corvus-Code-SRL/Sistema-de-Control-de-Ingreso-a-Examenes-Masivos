<?php

namespace App\Services\EntryControl;

use App\Models\Student;
use App\Models\User;
use App\Support\Identity\CiFingerprint;

/**
 * Busca por nombre o prefijo SIS e identifica por id, código SIS o huella del CI.
 */
class IdentificationService
{
    /** Veredicto de identify() cuando encuentra al estudiante. */
    public const IDENTIFIED = 'IDENTIFICADO';

    private EntryControlSnapshotService $snapshots;
    private StudentCiRegistry $registry;
    private CiFingerprint $fingerprint;
    private CiComparisonLimiter $limiter;

    public function __construct(
        EntryControlSnapshotService $snapshots,
        StudentCiRegistry $registry,
        CiFingerprint $fingerprint,
        CiComparisonLimiter $limiter
    ) {
        $this->snapshots = $snapshots;
        $this->registry = $registry;
        $this->fingerprint = $fingerprint;
        $this->limiter = $limiter;
    }

    public function identify(int $examId, array $input, User $actor): array
    {
        if (isset($input['id_estudiante'])) {
            $record = $this->snapshots->studentById($examId, (int) $input['id_estudiante']);
        } elseif (! empty($input['cod_sis'])) {
            $record = $this->snapshots->studentBySis($examId, (string) $input['cod_sis'])
                ?? $this->outsideStudentBy('cod_sis', (string) $input['cod_sis']);
        } else {
            $record = $this->recordByCi($examId, $actor, (string) $input['ci']);
        }

        if ($record === null) {
            return ['veredicto' => 'NO_ENCONTRADO', 'registro' => null];
        }

        return ['veredicto' => self::IDENTIFIED, 'registro' => $record];
    }

    /**
     * Identifica por CI exacto (por huella). Si varios estudiantes comparten la huella, gana el único que
     * pertenece al examen; si sigue habiendo más de uno hay que identificar por código SIS.
     */
    private function recordByCi(int $examId, User $actor, string $ci): ?array
    {
        $fingerprint = $this->fingerprint->ofText($ci);
        if ($fingerprint === null) {
            return null;
        }

        $this->limiter->hit($actor, $examId);
        $ids = $this->registry->studentIdsByFingerprint($fingerprint);
        $inExam = array_values(array_filter(array_map(
            fn (int $id): ?array => $this->snapshots->studentById($examId, $id),
            $ids
        )));

        if (count($inExam) === 1) {
            return $inExam[0];
        }

        return count($ids) === 1 && $inExam === [] ? $this->outsideStudentBy('id_estudiante', (string) $ids[0]) : null;
    }

    /**
     * Consulta solo el identificador exacto presentado; nunca añade ajenos al snapshot.
     * El ingreso con retraso (HU-037) la usa para el estudiante que no pertenece al examen.
     */
    public function outsideStudentBy(string $column, string $value): ?array
    {
        $student = Student::query()->where($column, $value)->first([
            'id_estudiante', 'cod_sis', 'foto_url',
            'nombre', 'apellido_paterno', 'apellido_materno',
        ]);
        if ($student === null) {
            return null;
        }

        return [
            'estudiante' => [
                'id_estudiante' => (int) $student->id_estudiante,
                'cod_sis' => $student->cod_sis,
                'ci_pendiente' => $this->registry->fingerprintOf((int) $student->id_estudiante) === null,
                'nombre_completo' => $student->nombre_completo,
                'carrera' => null,
                'foto_url' => $student->foto_url,
            ],
            'grupo' => null,
            'estado_habilitacion' => null,
            'ambiente_asignado' => null,
            'ingreso_previo' => null,
        ];
    }

    public function assistantBySis(int $examId, string $sis): ?array
    {
        return $this->snapshots->assistantBySis($examId, $sis);
    }

    public function searchByName(int $examId, User $actor, string $name): array
    {
        return $this->snapshots->search($examId, $actor, $name);
    }

    public function searchBySisPrefix(int $examId, User $actor, string $prefix): array
    {
        return $this->snapshots->searchBySisPrefix($examId, $actor, $prefix);
    }
}
