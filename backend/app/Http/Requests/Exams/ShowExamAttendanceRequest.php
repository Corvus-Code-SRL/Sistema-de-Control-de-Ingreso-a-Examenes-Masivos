<?php

namespace App\Http\Requests\Exams;

use App\Services\Exams\ExamAttendanceQueryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowExamAttendanceRequest extends FormRequest
{
    public function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $unassigned = ExamAttendanceQueryService::UNASSIGNED_ROOM_FILTER;

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'carrera' => $id,
            'ambiente' => $this->input('ambiente') === $unassigned ? [Rule::in([$unassigned])] : $id,
            'habilitacion' => ['nullable', Rule::in(['HABILITADO', 'NO_HABILITADO', 'CASO_ESPECIAL'])],
            'estado_ingreso' => ['nullable', Rule::in(['PENDIENTE', 'A_TIEMPO', 'CON_RETRASO', 'AUSENTE', 'NO_APLICA'])],
            'tipo_estudiante' => ['nullable', Rule::in(['regular', 'excepcional'])],
            'expulsados' => ['nullable', Rule::in(['1'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
