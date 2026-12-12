<?php

namespace App\Http\Requests\Incidents;

use App\Http\Requests\Concerns\SelectsEvidence;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class ShowIncidentReportRequest extends FormRequest
{
    use SelectsEvidence;

    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'incidents');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('No tiene permiso para consultar incidencias.');
    }

    public function rules(): array
    {
        return [];
    }
}
