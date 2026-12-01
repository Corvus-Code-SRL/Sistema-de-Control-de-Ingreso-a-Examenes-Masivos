<?php

namespace App\Services\EntryControl;

use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Tope de comparaciones de CI por cuenta operadora y examen (por minuto, en config/sciem.php).
 *
 * Frena el sondeo de CI desde una cuenta del control de ingreso. No bloquea al estudiante: el tope es de quien
 * opera, así que otra persona no puede dejar fuera a un estudiante real a fuerza de intentos.
 */
class CiComparisonLimiter
{
    private const WINDOW_SECONDS = 60;

    public function hit(User $actor, int $examId): void
    {
        $key = 'ci-comparacion:' . $examId . ':' . $actor->getKey();
        $max = (int) config('sciem.rate_limits.ci_comparacion');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            Log::warning('ci.comparaciones_excedidas', [
                'id_examen' => $examId,
                'id_usuario' => $actor->getKey(),
            ]);

            throw new ThrottleRequestsException(
                'Demasiadas comparaciones de CI. Espere un momento e intente de nuevo.',
                null,
                ['Retry-After' => RateLimiter::availableIn($key)]
            );
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);
    }
}
