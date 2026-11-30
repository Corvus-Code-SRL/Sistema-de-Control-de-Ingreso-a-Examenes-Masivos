<?php

namespace App\Http\Requests\Exams;

use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;

/** Sondeo liviano de los horarios oficiales de los exámenes del docente. */
class ListExamSchedulesRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'exam_schedule');
    }

    public function rules(): array
    {
        return [];
    }
}
