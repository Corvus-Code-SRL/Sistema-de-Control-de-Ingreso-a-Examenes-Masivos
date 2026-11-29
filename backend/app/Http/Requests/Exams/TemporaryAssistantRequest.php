<?php

namespace App\Http\Requests\Exams;

use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base de las peticiones sobre auxiliares temporales de un examen (HU-067).
 *
 * Opera una cuenta activa cuyo rol tiene la capacidad auxiliares.temporales (config sciem.access). Que el docente
 * sea el dueño del examen y que el examen siga programado o en curso lo decide TemporaryAssistantService.
 */
abstract class TemporaryAssistantRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'temporary_assistants');
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un docente puede administrar los auxiliares temporales de un examen.');
    }

    public function rules(): array
    {
        return [];
    }
}
