<?php

namespace App\Services\EntryControl;

use App\Models\User;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use Illuminate\Support\Facades\Log;

/**
 * Compara en el servidor el CI que escribió quien controla con la huella registrada del estudiante.
 *
 * Nunca devuelve ni registra el CI: solo el resultado. Solo se anota en el log el NO_COINCIDE (examen, cuenta y
 * estudiante). La pantalla muestra lo que la persona escribió y este resultado.
 */
class StudentCiMatcher
{
    /** No se escribió ningún CI. */
    public const NOT_PRESENTED = 'NO_PRESENTADO';

    private StudentCiRegistry $registry;
    private CiFingerprint $fingerprint;
    private CiComparisonLimiter $limiter;

    public function __construct(StudentCiRegistry $registry, CiFingerprint $fingerprint, CiComparisonLimiter $limiter)
    {
        $this->registry = $registry;
        $this->fingerprint = $fingerprint;
        $this->limiter = $limiter;
    }

    /** COINCIDE, NO_COINCIDE, NO_REGISTRADO (el estudiante aún no tiene CI) o NO_PRESENTADO. */
    public function check(int $examId, User $actor, int $studentId, ?string $presented): string
    {
        if ($presented === null || trim($presented) === '') {
            return self::NOT_PRESENTED;
        }

        $stored = $this->registry->fingerprintOf($studentId);
        if ($stored === null) {
            return CiFingerprint::NO_REGISTRADO;
        }

        $this->limiter->hit($actor, $examId);
        $ci = CiNumber::tryFromString($presented);
        $result = $ci === null ? CiFingerprint::NO_COINCIDE : $this->fingerprint->check($stored, $ci);

        if ($result === CiFingerprint::NO_COINCIDE) {
            Log::info('ci.no_coincide', [
                'id_examen' => $examId,
                'id_usuario' => $actor->getKey(),
                'id_estudiante' => $studentId,
                'resultado' => $result,
            ]);
        }

        return $result;
    }

    /**
     * Agrega estudiante.ci_estado a un registro ya identificado, para que evaluate() decida sin consultar nada.
     *
     * @param array{estudiante: array<string, mixed>} $record
     * @return array<string, mixed>
     */
    public function annotate(int $examId, User $actor, array $record, ?string $presented): array
    {
        $record['estudiante']['ci_estado'] = $this->check(
            $examId,
            $actor,
            (int) $record['estudiante']['id_estudiante'],
            $presented
        );

        return $record;
    }

    /** Resultado para guardar en intento_ingreso.ci_coincide: null si no hubo comparación. */
    public static function matchedFlag(?string $state): ?bool
    {
        if ($state === CiFingerprint::COINCIDE) {
            return true;
        }

        return $state === CiFingerprint::NO_COINCIDE ? false : null;
    }
}
