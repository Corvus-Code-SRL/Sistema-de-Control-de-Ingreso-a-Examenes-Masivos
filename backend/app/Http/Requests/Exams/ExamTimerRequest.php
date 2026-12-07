<?php

namespace App\Http\Requests\Exams;

use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class ExamTimerRequest extends FormRequest
{
    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->canUse($currentUser->id(), 'exam_timer');
    }

    protected function failedAuthorization()
    {
        throw new AuthorizationException('Solo el docente responsable del examen puede controlar su tiempo');
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }

        if ($this->isMethod('PUT')) {
            $max = $this->maxMinutes();

            return ['ajuste_minutos' => ['required', 'integer', 'not_in:0', "between:-{$max},{$max}"]];
        }

        return ['minutos' => ['required', 'integer', 'between:1,' . $this->maxMinutes()]];
    }

    public function messages(): array
    {
        return [
            'minutos.*' => 'Indique un número entero de minutos entre 1 y ' . $this->maxMinutes() . '.',
            'ajuste_minutos.*' => 'Indique un número entero de minutos para sumar o restar, distinto de cero, '
                . 'de hasta ' . $this->maxMinutes() . '.',
        ];
    }

    private function maxMinutes(): int
    {
        return (int) config('sciem.examen_horario.duracion_maxima_min');
    }
}
