<?php

namespace App\Services\Security;

use App\Models\User;
use Generator;
use Illuminate\Database\QueryException;

/**
 * Códigos de acceso generados por el sistema para las cuentas sin código SIS: un prefijo seguido de un número
 * de un rango (INV1000 a INV9999 para docentes invitados, TMP para auxiliares temporales).
 *
 * Solo propone candidatos y reconoce la colisión: quien crea la cuenta prueba cada uno dentro de su transacción
 * y conserva el primero que no choque con usuario.cod_sis.
 */
class AccessCodeGenerator
{
    /** Intentos al azar antes de buscar uno de los códigos que aún quedan libres. */
    private const RANDOM_ATTEMPTS = 10;

    private const UNIQUE_VIOLATION = '23505';

    /**
     * Primero al azar y, si todos chocan, los que realmente quedan libres. Cuando no queda ninguno, el
     * generador termina.
     *
     * @return Generator<int, string>
     */
    public function candidates(string $prefix, int $min, int $max): Generator
    {
        for ($attempt = 0; $attempt < self::RANDOM_ATTEMPTS; $attempt++) {
            yield $prefix . random_int($min, $max);
        }

        $used = User::query()
            ->where('cod_sis', 'like', $prefix . '%')
            ->pluck('cod_sis')
            ->all();

        $free = array_diff($this->allCodes($prefix, $min, $max), $used);
        shuffle($free);

        foreach (array_slice($free, 0, self::RANDOM_ATTEMPTS) as $code) {
            yield $code;
        }
    }

    /** Un código libre en este momento, o null si ya no queda ninguno. */
    public function firstFree(string $prefix, int $min, int $max): ?string
    {
        foreach ($this->candidates($prefix, $min, $max) as $code) {
            if (! $this->exists($code)) {
                return $code;
            }
        }

        return null;
    }

    public function exists(string $code): bool
    {
        return User::whereRaw('upper(cod_sis) = ?', [$code])->exists();
    }

    public function isCollision(QueryException $e): bool
    {
        return (string) $e->getCode() === self::UNIQUE_VIOLATION && strpos($e->getMessage(), 'cod_sis') !== false;
    }

    /** @return array<int, string> */
    private function allCodes(string $prefix, int $min, int $max): array
    {
        return array_map(fn (int $number) => $prefix . $number, range($min, $max));
    }
}
