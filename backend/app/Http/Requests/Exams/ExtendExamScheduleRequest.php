<?php

namespace App\Http\Requests\Exams;

use App\Services\Exams\ExamTimingService;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExtendExamScheduleRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'exam_extension');
    }

    public function rules(ExamTimingService $timing): array
    {
        return [
            'minutos_adicionales' => ['required', 'integer', Rule::in($timing->extensionOptions())],
        ];
    }

    public function messages(): array
    {
        return ['minutos_adicionales.in' => 'Elija una de las ampliaciones disponibles.'];
    }

    public function attributes(): array
    {
        return ['minutos_adicionales' => 'minutos adicionales'];
    }
}
