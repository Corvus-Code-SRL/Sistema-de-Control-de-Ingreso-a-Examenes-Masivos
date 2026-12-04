<?php

namespace App\Services\Security;

use App\Exceptions\Security\TemporaryAccountEndedException;
use App\Models\Session;
use App\Models\TemporaryAssistant;
use App\Models\User;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Support\SisCode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Vigencia de la cuenta de un auxiliar temporal (HU-067): cuándo vence, si ya terminó y cómo se cierra.
 *
 * El vencimiento no se guarda: es la hora de config('sciem.auxiliar_temporal.hora_fin') del día del examen, en la
 * zona horaria del campus. Si el examen cambia de fecha mientras está programado, el vencimiento lo sigue.
 *
 * Lo comparten el inicio de sesión, el middleware de cuenta activa, la tarea de vencimiento y las lecturas.
 * Cerrar una cuenta (`close`) es idempotente: nunca se borra ni se reactiva.
 */
class TemporaryAssistantLifetime
{
    public const STATE_ACTIVE = 'ACTIVO';
    public const STATE_EXPIRED = 'VENCIDO';
    public const STATE_DEACTIVATED = 'DESACTIVADO';

    private AuditLogService $auditLog;
    private SessionRegistry $sessions;

    private EntryControlSnapshotService $snapshots;

    public function __construct(
        AuditLogService $auditLog,
        SessionRegistry $sessions,
        EntryControlSnapshotService $snapshots
    ) {
        $this->auditLog = $auditLog;
        $this->sessions = $sessions;
        $this->snapshots = $snapshots;
    }

    /** Momento en que vence la cuenta de un examen de la fecha dada (Y-m-d). */
    public function expiresAt(string $examDate): Carbon
    {
        return Carbon::parse(
            $examDate . ' ' . config('sciem.auxiliar_temporal.hora_fin'),
            config('sciem.zona_horaria')
        );
    }

    public function hasExpired(string $examDate, ?CarbonInterface $now = null): bool
    {
        return ($now ?? Carbon::now())->greaterThan($this->expiresAt($examDate));
    }

    /**
     * Estado de la cuenta: Desactivado si se cerró por otro motivo que el vencimiento, Vencido si se cerró por
     * vencimiento o ya pasó su hora (aunque la tarea aún no la haya cerrado), Activo en otro caso.
     */
    public function stateOf(TemporaryAssistant $profile, string $examDate, ?CarbonInterface $now = null): string
    {
        if ($profile->isClosed()) {
            return $profile->motivo_fin === TemporaryAssistant::END_EXPIRED
                ? self::STATE_EXPIRED
                : self::STATE_DEACTIVATED;
        }

        return $this->hasExpired($examDate, $now) ? self::STATE_EXPIRED : self::STATE_ACTIVE;
    }

    /** Perfil de la cuenta si es de un auxiliar temporal; el prefijo del código evita la consulta en las demás. */
    public function profileOf(User $user): ?TemporaryAssistant
    {
        if (! SisCode::isTemporary(SisCode::normalize($user->cod_sis))) {
            return null;
        }

        return TemporaryAssistant::query()->with('exam:id_examen,fecha')->find($user->id_usuario);
    }

    /** ¿La cuenta es de un auxiliar temporal cuya vigencia ya terminó (por la fecha o porque se cerró)? */
    public function hasEnded(User $user): bool
    {
        $profile = $this->profileOf($user);

        return $profile !== null
            && $this->stateOf($profile, $profile->exam->fecha->toDateString()) !== self::STATE_ACTIVE;
    }

    /**
     * Si la vigencia de la cuenta terminó, la cierra por vencimiento cuando faltaba cerrarla y responde 403.
     * Una cuenta que no es temporal, o que sigue vigente, pasa sin cambios.
     *
     * @throws TemporaryAccountEndedException
     */
    public function assertValid(User $user): void
    {
        $profile = $this->profileOf($user);

        if ($profile === null) {
            return;
        }

        if ($this->stateOf($profile, $profile->exam->fecha->toDateString()) === self::STATE_ACTIVE) {
            return;
        }

        $this->close($user->id_usuario, TemporaryAssistant::END_EXPIRED, $user->id_usuario);

        throw new TemporaryAccountEndedException();
    }

    /**
     * Cierra la cuenta: deja el motivo, la deshabilita y revoca sus sesiones (REVOCADA, con la hora del cierre).
     *
     * Devuelve false si ya estaba cerrada (no repite nada). Al vencer, la bitácora registra
     * VENCER_AUXILIAR_TEMPORAL; en los demás motivos, DESACTIVAR_AUXILIAR_TEMPORAL. Solo se guardan los campos de
     * la lista: nunca la contraseña.
     */
    public function close(string $userId, string $reason, string $actorId): bool
    {
        $closed = DB::transaction(function () use ($userId, $reason, $actorId): ?array {
            $profile = TemporaryAssistant::query()->whereKey($userId)->lockForUpdate()->first();

            if ($profile === null || $profile->isClosed()) {
                return null;
            }

            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $closedAt = Carbon::now();
            $before = $this->auditValues($profile, $user->estado);

            $profile->forceFill(['fecha_fin' => $closedAt, 'motivo_fin' => $reason])->save();
            $user->forceFill(['estado' => User::ESTADO_INACTIVO])->save();
            $this->sessions->closeAll($user, Session::REVOKED);
            $user->tokens()->delete();

            $this->auditLog->registrar(
                $reason === TemporaryAssistant::END_EXPIRED
                    ? 'VENCER_AUXILIAR_TEMPORAL'
                    : 'DESACTIVAR_AUXILIAR_TEMPORAL',
                'auxiliar_temporal',
                $before,
                $this->auditValues($profile, $user->estado),
                $actorId
            );

            return [(int) $profile->id_examen, $user];
        });

        if ($closed === null) {
            return false;
        }

        // La cuenta ya no entra; si Redis falla, sacarla de la foto del control no deshace el cierre.
        rescue(fn () => $this->snapshots->removeAssistant(...$closed));

        return true;
    }

    /**
     * Lista explícita de lo que llega a la bitácora de esta cuenta: ni contraseña, ni CI, ni teléfono.
     *
     * @return array{id_usuario: string, id_examen: int, estado: string, fecha_fin: ?string, motivo_fin: ?string}
     */
    public function auditValues(TemporaryAssistant $profile, string $status): array
    {
        return [
            'id_usuario' => $profile->id_usuario,
            'id_examen' => (int) $profile->id_examen,
            'estado' => $status,
            'fecha_fin' => $profile->fecha_fin === null ? null : $profile->fecha_fin->toIso8601String(),
            'motivo_fin' => $profile->motivo_fin,
        ];
    }
}
