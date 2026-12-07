<?php

namespace App\Support\Audit;

use App\Models\Action;
use App\Support\SystemAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Decide qué firmas de las cuentas de sistema se ven en la bitácora.
 *
 * Los seeders y el alta inicial firman con la cuenta de sistema decenas de operaciones de preparación
 * (permisos, pantallas, primer administrador) que no le sirven a nadie y exponen detalles internos. Solo se
 * muestran las automatizaciones de la lista blanca `sciem.bitacora.acciones_sistema_visibles`; cualquier otra
 * operación firmada por una cuenta de sistema queda oculta, también las que se agreguen en el futuro.
 */
class SystemAuditVisibility
{
    /** Restringe la consulta de `log` a las filas visibles. */
    public function apply(Builder $query): Builder
    {
        return $query->where(function (Builder $visible) {
            $visible->whereNotIn('log.id_usuario', $this->systemAccountIds())
                ->orWhere(function (Builder $whitelisted) {
                    $this->whitelist($whitelisted);
                });
        });
    }

    private function systemAccountIds(): \Illuminate\Database\Query\Builder
    {
        return DB::table('usuario')->whereIn('cod_sis', SystemAccounts::codes())->select('id_usuario');
    }

    private function whitelist(Builder $query): void
    {
        $entries = (array) config('sciem.bitacora.acciones_sistema_visibles', []);

        // Sin lista no se muestra nada de sistema: el filtro nunca queda abierto por una configuración vacía.
        $query->whereRaw('1 = 0');

        foreach ($entries as $entry) {
            $query->orWhere(function (Builder $match) use ($entry) {
                $match->whereIn(
                    'log.id_accion',
                    Action::query()->where('operacion', (string) ($entry['accion'] ?? ''))->select('id_accion')
                );

                if (isset($entry['tabla'])) {
                    $match->where('log.tabla_afectada', (string) $entry['tabla']);
                }
            });
        }
    }
}
