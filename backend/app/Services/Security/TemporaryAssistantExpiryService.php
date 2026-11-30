<?php

namespace App\Services\Security;

use App\Models\TemporaryAssistant;
use App\Support\SystemActor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Tarea programada de HU-067: cierra por vencimiento las cuentas de auxiliares temporales cuyo día de examen ya
 * terminó. Se firma con la cuenta de sistema, porque ninguna persona con sesión la ejecuta.
 *
 * Es el único código de la API autorizado a usar SystemActor (SystemActorOnlyForSeedersTest). Es idempotente: una
 * cuenta ya cerrada no se vuelve a tocar, y nunca borra ni reactiva nada. Aunque la tarea se retrase, el estado
 * y el acceso ya se calculan por la fecha (TemporaryAssistantLifetime).
 */
class TemporaryAssistantExpiryService
{
    private TemporaryAssistantLifetime $lifetime;
    private SystemActor $systemActor;

    public function __construct(TemporaryAssistantLifetime $lifetime, SystemActor $systemActor)
    {
        $this->lifetime = $lifetime;
        $this->systemActor = $systemActor;
    }

    /** @return int cuántas cuentas cerró en esta corrida */
    public function expireDue(): int
    {
        $actorId = $this->systemActor->id();

        if ($actorId === null || ! DB::table('usuario')->where('id_usuario', $actorId)->exists()) {
            throw new LogicException('El vencimiento de auxiliares temporales necesita la cuenta de sistema.');
        }

        $now = Carbon::now(config('sciem.zona_horaria'))->format('Y-m-d H:i:s');

        $due = TemporaryAssistant::query()
            ->join('examen', 'examen.id_examen', '=', 'auxiliar_temporal.id_examen')
            ->whereNull('auxiliar_temporal.fecha_fin')
            ->whereRaw('(examen.fecha + ?::time) < ?::timestamp', [config('sciem.auxiliar_temporal.hora_fin'), $now])
            ->pluck('auxiliar_temporal.id_usuario');

        $closed = 0;

        foreach ($due as $userId) {
            if ($this->lifetime->close((string) $userId, TemporaryAssistant::END_EXPIRED, $actorId)) {
                $closed++;
            }
        }

        return $closed;
    }
}
