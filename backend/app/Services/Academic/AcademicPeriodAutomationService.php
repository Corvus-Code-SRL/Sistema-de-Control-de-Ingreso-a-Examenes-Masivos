<?php

namespace App\Services\Academic;

use App\Models\Period;
use App\Services\Security\AuditLogService;
use App\Support\SystemActor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Decide cuál es el período vigente sin pasar por una pantalla: en el despliegue (bootstrap) y, si se habilita,
 * en la tarea diaria (advance). Nunca activa el período 0 y nunca cambia un período vigente que sigue en curso.
 */
class AcademicPeriodAutomationService
{
    private AuditLogService $auditLog;

    private SystemActor $systemActor;

    private AcademicPeriodCalendarService $calendar;

    public function __construct(
        AuditLogService $auditLog,
        SystemActor $systemActor,
        AcademicPeriodCalendarService $calendar
    ) {
        $this->auditLog = $auditLog;
        $this->systemActor = $systemActor;
        $this->calendar = $calendar;
    }

    /**
     * Despliegue: asegura los períodos y activa el de hoy solo si ninguno está vigente.
     *
     * @return array{creados: int, vigente: string|null, cambio: bool}
     */
    public function bootstrap(): array
    {
        return $this->execute(false);
    }

    /**
     * Tarea diaria: además del bootstrap, reemplaza el vigente cuando su fecha de fin ya pasó.
     *
     * @return array{creados: int, vigente: string|null, cambio: bool}
     */
    public function advance(): array
    {
        return $this->execute(true);
    }

    /** @return array{creados: int, vigente: string|null, cambio: bool} */
    private function execute(bool $replaceExpired): array
    {
        return DB::transaction(function () use ($replaceExpired): array {
            $actorId = $this->systemActorId();
            $today = Carbon::now((string) config('sciem.zona_horaria', 'America/La_Paz'));

            $created = $this->calendar->ensurePeriods($today, $actorId);
            $current = Period::query()->current()->lockForUpdate()->first();
            $target = $this->calendar->periodFor($today);
            $changed = false;

            if ($target !== null && $this->mustActivate($current, $target, $today, $replaceExpired)) {
                $this->activate($current, $target, $actorId);
                $current = $target;
                $changed = true;
            }

            return [
                'creados' => $created,
                'vigente' => $current === null ? null : $this->label($current),
                'cambio' => $changed,
            ];
        });
    }

    /** Sin vigente se activa siempre; con vigente, solo en la tarea diaria y si ya terminó. */
    private function mustActivate(?Period $current, Period $target, Carbon $today, bool $replaceExpired): bool
    {
        if ($current === null) {
            return true;
        }

        if (! $replaceExpired || $current->id_gestion_periodo === $target->id_gestion_periodo) {
            return false;
        }

        return $current->fecha_fin !== null && $current->fecha_fin < $today->toDateString();
    }

    private function activate(?Period $current, Period $target, string $actorId): void
    {
        if ($current !== null) {
            $before = $this->calendar->auditData($current);
            $current->forceFill(['vigente' => false])->save();
            $this->auditLog->registrar(
                'MODIFICAR',
                'gestion_periodo',
                $before + ['motivo' => 'PERIODO_DEJA_DE_ESTAR_VIGENTE'],
                $this->calendar->auditData($current) + ['motivo' => 'AUTOMATIZACION'],
                $actorId
            );
        }

        $before = $this->calendar->auditData($target);
        $target->forceFill(['vigente' => true])->save();
        $this->auditLog->registrar(
            'MODIFICAR',
            'gestion_periodo',
            $before + ['motivo' => 'PERIODO_NO_VIGENTE'],
            $this->calendar->auditData($target) + ['motivo' => 'AUTOMATIZACION'],
            $actorId
        );
    }

    private function systemActorId(): string
    {
        $actorId = $this->systemActor->id();

        if ($actorId === null || ! DB::table('usuario')->where('id_usuario', $actorId)->exists()) {
            throw new LogicException('La automatización de períodos necesita la cuenta de sistema.');
        }

        return (string) $actorId;
    }

    /** Etiqueta estándar «{codigo}/{anio}» del período. */
    private function label(Period $period): string
    {
        return (string) Period::query()->withLabel()->findOrFail($period->id_gestion_periodo)->label;
    }
}
