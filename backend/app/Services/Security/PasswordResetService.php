<?php

namespace App\Services\Security;

use App\Exceptions\Security\PasswordResetException;
use App\Exceptions\Security\SystemAccountProtectedException;
use App\Models\Session;
use App\Models\User;
use App\Support\GeneratedPassword;
use App\Support\SisCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Restablece la contraseña de una cuenta: el Administrador entrega una contraseña temporal a quien la olvidó.
 *
 * La contraseña se genera con GeneratedPassword y solo viaja en la respuesta: se guarda hasheada y la cuenta queda
 * obligada a cambiarla en su próximo ingreso (EnsurePasswordIsChanged). La anterior deja de servir y se cierran las
 * sesiones abiertas de la cuenta. En la bitácora queda la operación, nunca la contraseña.
 */
class PasswordResetService
{
    private AuditLogService $auditLog;

    private SessionRegistry $sessions;

    public function __construct(AuditLogService $auditLog, SessionRegistry $sessions)
    {
        $this->auditLog = $auditLog;
        $this->sessions = $sessions;
    }

    /** @return array{usuario: User, contrasenia: string} */
    public function reset(User $user, string $actorId): array
    {
        if ($user->isSystemAccount()) {
            throw SystemAccountProtectedException::password();
        }

        if ($user->id_usuario === $actorId) {
            throw PasswordResetException::ownAccount();
        }

        if (SisCode::isTemporary(SisCode::normalize($user->cod_sis))) {
            throw PasswordResetException::temporaryAccount();
        }

        return DB::transaction(function () use ($user, $actorId): array {
            $locked = User::query()->whereKey($user->id_usuario)->lockForUpdate()->firstOrFail();

            if ($locked->estado !== User::ESTADO_ACTIVO) {
                throw PasswordResetException::disabledAccount();
            }

            $mustChangeBefore = (bool) $locked->debe_cambiar_contrasenia;
            $password = GeneratedPassword::make();

            $locked->forceFill([
                'contrasenia' => Hash::make($password),
                'debe_cambiar_contrasenia' => true,
            ])->save();

            // Primero las sesiones, para que queden cerradas con el motivo real; después los tokens.
            $this->sessions->closeAll($locked, Session::REVOKED);
            $locked->tokens()->delete();

            $this->auditLog->registrar(
                'RESTABLECER_CONTRASENIA',
                'usuario',
                ['id_usuario' => $locked->id_usuario, 'debe_cambiar_contrasenia' => $mustChangeBefore],
                [
                    'id_usuario' => $locked->id_usuario,
                    'debe_cambiar_contrasenia' => true,
                    'contrasenia_restablecida' => true,
                ],
                $actorId
            );

            return ['usuario' => $locked, 'contrasenia' => $password];
        });
    }
}
