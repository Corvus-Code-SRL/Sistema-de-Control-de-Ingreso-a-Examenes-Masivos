<?php

namespace App\Http\Requests\Exams;

use App\Models\Role;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;

class ListAssistantScheduleRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->hasAnyActiveRole($currentUser->id(), [Role::AUXILIAR]);
    }

    public function rules(): array
    {
        return [];
    }
}
