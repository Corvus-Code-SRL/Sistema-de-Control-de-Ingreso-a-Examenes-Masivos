<?php

namespace App\Http\Requests\Academic;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * «Mis grupos» del Auxiliar: la ejerce quien tiene la función assistant_groups (el Auxiliar; no el
 * Auxiliar temporal ni el docente).
 */
class ListAssistantGroupsRequest extends AssistantManagementRequest
{
    protected function feature(): string
    {
        return 'assistant_groups';
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un auxiliar de grupo puede consultar sus grupos.');
    }
}
