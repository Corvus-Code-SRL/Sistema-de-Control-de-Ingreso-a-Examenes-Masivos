<?php

namespace App\Support\Database;

use App\Support\Identity\CiFingerprint;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Convierte, por lotes, un CI guardado en claro a su huella (RNF de CI cifrado). Lo usan las migraciones que
 * quitan el CI en claro.
 *
 * Es idempotente: cada lote va en su propia transacción y solo toma las filas que todavía no tienen huella, así que
 * al repetirla continúa donde quedó. Dentro de una migración esa transacción es anidada (punto de guardado): si la
 * migración aborta, se revierte también lo convertido. Un CI que no cumple el formato no se convierte: se
 * devuelve el identificador de su fila para que la migración aborte (nunca con el CI).
 */
class CiFingerprintBackfill
{
    public const BATCH_SIZE = 500;

    private CiFingerprint $fingerprint;

    public function __construct(CiFingerprint $fingerprint)
    {
        $this->fingerprint = $fingerprint;
    }

    /**
     * @return array<int, string> identificadores de las filas con un CI de formato inválido
     */
    public function run(string $table, string $keyColumn, string $plainColumn, string $fingerprintColumn): array
    {
        $invalid = [];
        $last = null;

        do {
            $rows = $this->pending($table, $plainColumn, $fingerprintColumn)
                ->when($last !== null, fn (Builder $query) => $query->where($keyColumn, '>', $last))
                ->orderBy($keyColumn)
                ->limit(self::BATCH_SIZE)
                ->get([$keyColumn, $plainColumn]);

            DB::transaction(function () use ($rows, $table, $keyColumn, $plainColumn, $fingerprintColumn, &$invalid): void {
                foreach ($rows as $row) {
                    $fingerprint = $this->fingerprint->ofText((string) $row->{$plainColumn});

                    if ($fingerprint === null) {
                        $invalid[] = (string) $row->{$keyColumn};
                        continue;
                    }

                    DB::table($table)
                        ->where($keyColumn, $row->{$keyColumn})
                        ->update([$fingerprintColumn => $fingerprint]);
                }
            });

            $last = $rows->isEmpty() ? null : $rows->last()->{$keyColumn};
        } while (! $rows->isEmpty());

        return $invalid;
    }

    /** Filas con CI en claro que todavía no tienen huella (un texto en blanco cuenta como sin CI). */
    public function pending(string $table, string $plainColumn, string $fingerprintColumn): Builder
    {
        return DB::table($table)
            ->whereNotNull($plainColumn)
            ->whereRaw("btrim({$plainColumn}) <> ''")
            ->whereNull($fingerprintColumn);
    }
}
