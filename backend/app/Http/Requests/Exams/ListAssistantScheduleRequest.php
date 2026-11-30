<?php

namespace App\Http\Requests\Exams;

use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;

class ListAssistantScheduleRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'assistant_schedule');
    }

    public function rules(): array
    {
        return [];
    }
}
