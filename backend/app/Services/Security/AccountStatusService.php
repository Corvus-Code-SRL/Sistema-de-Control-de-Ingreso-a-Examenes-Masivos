<?php

namespace App\Services\Security;

use App\Exceptions\Security\AccountStatusException;
use App\Exceptions\Security\SystemAccountProtectedException;
use App\Models\Role;
use App\Models\Session;
use App\Models\User;
use App\Support\SisCode;
use Illuminate\Support\Facades\DB;

/**
 * Habilita y deshabilita cuentas (RNF-02).
 *
 * Una cuenta deshabilitada no inicia sesión y la que tenía abierta deja de funcionar en su siguiente
 * petición (EnsureAccountIsActive); además se cierran sus sesiones y se borran sus tokens al deshabilitarla.
 * La fecha de deshabilitación la usa la Central de riesgo para saber desde cuándo un docente está inactivo.
 */
class AccountStatusService
{
    private AuditLogService $auditLog;

    private SessionRegistry $sessions;

    public function __construct(AuditLogService $auditLog, SessionRegistry $sessions)
    {
        $this->auditLog = $auditLog;
        $this->sessions = $sessions;
    }

    public function disable(User $user, string $actorId): User
    {
        $this->assertManageable($user);

        if ($user->id_usuario === $actorId) {
            throw AccountStatusException::ownAccount();
        }

        return DB::transaction(function () use ($user, $actorId): User {
            $locked = User::query()->whereKey($user->id_usuario)->lockForUpdate()->firstOrFail();

            if ($locked->estado === User::ESTADO_INACTIVO) {
                throw AccountStatusException::alreadyDisabled();
            }

            $this->assertNotLastAdministrator($locked);

            $before = $this->auditValues($locked);

            $locked->forceFill([
                'estado' => User::ESTADO_INACTIVO,
                'fecha_deshabilitacion' => now(),
            ])->save();

            // Primero las sesiones, para que queden cerradas con el motivo real; después los tokens.
            $this->sessions->closeAll($locked, Session::REVOKED);
            $locked->tokens()->delete();

            $this->auditLog->registrar(
                'DESHABILITAR_CUENTA',
                'usuario',
                $before,
                $this->auditValues($locked),
                $actorId
            );

            return $locked->load('activeRoles');
        });
    }

    public function enable(User $user, string $actorId): User
    {
        $this->assertManageable($user);

        return DB::transaction(function () use ($user, $actorId): User {
            $locked = User::query()->whereKey($user->id_usuario)->lockForUpdate()->firstOrFail();

            if ($locked->estado === User::ESTADO_ACTIVO) {
                throw AccountStatusException::alreadyEnabled();
            }

            $before = $this->auditValues($locked);

            $locked->forceFill(['estado' => User::ESTADO_ACTIVO, 'fecha_deshabilitacion' => null])->save();

            $this->auditLog->registrar(
                'HABILITAR_CUENTA',
                'usuario',
                $before,
                $this->auditValues($locked),
                $actorId
            );

            return $locked->load('activeRoles');
        });
    }

    private function assertManageable(User $user): void
    {
        if ($user->isSystemAccount()) {
            throw SystemAccountProtectedException::status();
        }

        if (SisCode::isTemporary(SisCode::normalize($user->cod_sis))) {
            throw AccountStatusException::temporaryAccount();
        }
    }

    /**
     * Deja siempre al menos un Administrador activo. La cuenta de sistema no cuenta: nadie puede entrar con ella.
     * Las demás cuentas administradoras se bloquean para que dos peticiones simultáneas no dejen cero.
     */
    private function assertNotLastAdministrator(User $user): void
    {
        $isAdministrator = $user->activeRoles()->where('rol.nombre_rol', Role::ADMINISTRADOR)->exists();

        if (! $isAdministrator) {
            return;
        }

        $others = User::query()
            ->excludingSystem()
            ->where('estado', User::ESTADO_ACTIVO)
            ->where('id_usuario', '!=', $user->id_usuario)
            ->whereHas('activeRoles', fn ($role) => $role->where('rol.nombre_rol', Role::ADMINISTRADOR))
            ->lockForUpdate()
            ->limit(1)
            ->pluck('id_usuario');

        if ($others->isEmpty()) {
            throw AccountStatusException::lastAdministrator();
        }
    }

    /** @return array{id_usuario: string, estado: string, fecha_deshabilitacion: ?string} */
    private function auditValues(User $user): array
    {
        $disabledAt = $user->fecha_deshabilitacion;

        return [
            'id_usuario' => $user->id_usuario,
            'estado' => $user->estado,
            'fecha_deshabilitacion' => $disabledAt === null ? null : $disabledAt->toIso8601String(),
        ];
    }
}
