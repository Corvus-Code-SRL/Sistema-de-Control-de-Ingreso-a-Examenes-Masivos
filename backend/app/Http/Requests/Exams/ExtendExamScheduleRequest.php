<?php

namespace App\Http\Requests\Exams;

use App\Models\Exam;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;

class ExtendExamScheduleRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->isTeacher($currentUser->id());
    }

    public function rules(): array
    {
        return [
            'minutos_adicionales' => ['required', 'integer', 'min:1', 'max:' . Exam::MAX_DURATION_MINUTES],
        ];
    }

    public function attributes(): array
    {
        return ['minutos_adicionales' => 'minutos adicionales'];
    }
}
