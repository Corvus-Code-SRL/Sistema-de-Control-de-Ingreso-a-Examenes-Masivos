<?php

namespace App\Http\Requests\Academic;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Solicitar registro previo (HU-070). Solo un docente activo; que la nómina sea suya lo decide
 * IdentityLinkRequestService (403 «No tiene permiso sobre esta nómina»).
 */
class IdentityLinkRequestRequest extends GroupManagementRequest
{
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un docente puede solicitar el registro previo.');
    }

    public function rules(): array
    {
        if ($this->route('id_grupo') === null) {
            return [];
        }

        return ['id_grupo' => ['required', 'integer', 'min:1', 'max:' . self::MAX_ID]];
    }

    /** El grupo llega como parámetro de ruta. */
    public function validationData(): array
    {
        return array_merge(parent::validationData(), $this->route()->parameters());
    }

    public function groupId(): int
    {
        return (int) $this->route('id_grupo');
    }
}
