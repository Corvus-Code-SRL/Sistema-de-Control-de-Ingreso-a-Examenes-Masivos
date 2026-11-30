<?php

namespace App\Support\Audit;

use App\Models\Session;

/**
 * Sesión (dispositivo) de la petición en curso, para unir cada fila de la bitácora con la sesión desde la que
 * se hizo.
 *
 * No resuelve a nadie por su cuenta: el middleware TrackAuditSession le entrega el token de la petición y
 * lo olvida al terminar. Sin token (tareas programadas, seeders, comandos) la sesión es null. Una prueba
 * decide la sesión con forToken() o forSession(), igual que decide al usuario pasándolo por argumento.
 *
 * La sesión de la petición es de quien hace la petición. Una fila de bitácora firmada por otra cuenta (por
 * ejemplo, el cierre de la sesión de un auxiliar temporal que desactiva su docente) no puede llevarla: la
 * clave foránea (id_sesion, id_usuario) de `log` lo rechazaría. Por eso AuditLogService pide sessionIdFor().
 *
 * Se registra como singleton: es la misma instancia durante toda la petición.
 */
class AuditContext
{
    private ?int $tokenId = null;

    private ?int $sessionId = null;

    private ?string $ownerId = null;

    private bool $resolved = true;

    private bool $ownerKnown = true;

    /** El token con el que se autenticó la petición; la sesión se busca solo si se escribe en la bitácora. */
    public function forToken(?int $tokenId): void
    {
        $this->tokenId = $tokenId !== null && $tokenId > 0 ? $tokenId : null;
        $this->sessionId = null;
        $this->ownerId = null;
        $this->resolved = $this->tokenId === null;
        $this->ownerKnown = true;
    }

    /** Una sesión ya conocida (por ejemplo, la que se acaba de abrir); su dueña se busca si hace falta. */
    public function forSession(?int $sessionId): void
    {
        $this->tokenId = null;
        $this->sessionId = $sessionId;
        $this->ownerId = null;
        $this->resolved = true;
        $this->ownerKnown = $sessionId === null;
    }

    public function reset(): void
    {
        $this->forToken(null);
    }

    /** Una sola consulta por petición, y solo cuando hace falta. */
    public function sessionId(): ?int
    {
        if (! $this->resolved) {
            $session = Session::where('id_token', $this->tokenId)->first(['id_sesion', 'id_usuario']);
            $this->sessionId = $session === null ? null : (int) $session->id_sesion;
            $this->ownerId = $session === null ? null : (string) $session->id_usuario;
            $this->resolved = true;
            $this->ownerKnown = true;
        }

        return $this->sessionId;
    }

    /** La sesión de la petición, solo si es de la cuenta indicada; null si es de otra o no hay sesión. */
    public function sessionIdFor(string $userId): ?int
    {
        $sessionId = $this->sessionId();

        if ($sessionId === null) {
            return null;
        }

        if (! $this->ownerKnown) {
            $owner = Session::where('id_sesion', $sessionId)->value('id_usuario');
            $this->ownerId = $owner === null ? null : (string) $owner;
            $this->ownerKnown = true;
        }

        return $this->ownerId === $userId ? $sessionId : null;
    }
}
