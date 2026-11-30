<?php

namespace App\Http\Requests\Exams;

use App\Models\Exam;
use App\Services\Security\UserRoleService;
use App\Support\CurrentUser;
use App\Support\RecordStatus;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Información general de un examen: la misma al crearlo y al modificarlo.
 *
 * Aquí se valida la forma de los datos y que existan en los catálogos. Que el par
 * ExamService comprueba que el par materia-carrera esté activo.
 */
abstract class ExamRequest extends FormRequest
{
    /**
     * Categorías con las que se puede crear o editar un examen. El tipo de base de datos
     * public.categoria_examen conserva ADMISION por los registros existentes, pero ya no se ofrece.
     */
    private const CATEGORIES = ['REGULAR', 'MESA'];

    /** Límite de las columnas integer de PostgreSQL: un id mayor rompería la consulta. */
    private const MAX_ID = 2147483647;

    public function authorize(CurrentUser $currentUser, UserRoleService $roles): bool
    {
        return $roles->isTeacher($currentUser->id());
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo un docente puede registrar o modificar exámenes.');
    }

    public function rules(): array
    {

        $careerId = filter_var(
            $this->input('id_carrera'),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => self::MAX_ID,
                ],
            ]
        );

        $subjectRules = [
            'bail',
            'required',
            'integer',
            'min:1',
            'max:' . self::MAX_ID,
        ];

        if ($careerId !== false) {
            $subjectRules[] = Rule::exists('materia_carrera', 'id_materia')
                ->where(function ($query) use ($careerId) {
                    $query->where('id_carrera', $careerId);
                });
        }

        return [
            'nombre_examen' => ['required', 'string', 'max:25'],
            'id_carrera'    => ['bail', 'required', 'integer', 'min:1', 'max:' . self::MAX_ID],
            'id_materia'    => $subjectRules,
            'categoria'     => ['sometimes', 'required', 'string', Rule::in(self::CATEGORIES)],
            'fecha'         => ['required', 'date_format:Y-m-d'],
            'hora_inicio'   => ['required', 'date_format:H:i'],
            // Menos de un día: la hora de fin se guarda como hora del día.
            'duracion'      => [
                'required', 'integer', 'min:1', 'max:' . config('sciem.examen_horario.duracion_maxima_min'),
            ],
            'minutos_apertura' => ['bail', 'sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'ambientes'     => ['required', 'array', 'min:1'],
            'ambientes.*'   => [
                'bail',
                'required',
                'integer',
                'min:1',
                'max:' . self::MAX_ID,
                'distinct',
                Rule::exists('ambiente', 'id_ambiente')->where('estado', RecordStatus::ACTIVE),
            ],
            'normas'        => ['nullable', 'string', 'max:255'],
            'confirmar_advertencias' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Fecha y hora juntas no pueden quedar en el pasado. Se comparan en la hora local
     * del campus: la aplicación corre en UTC y el examen se registra en hora local.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['fecha', 'hora_inicio'])) {
                return;
            }

            $timezone = config('sciem.zona_horaria');
            $startsAt = Carbon::createFromFormat(
                'Y-m-d H:i',
                $this->input('fecha') . ' ' . $this->input('hora_inicio'),
                $timezone
            );

            if ($startsAt->lessThanOrEqualTo(Carbon::now($timezone))) {
                $validator->errors()->add(
                    'fecha',
                    'La fecha y hora deben ser posteriores a la actual'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'nombre_examen.required' => 'El nombre del examen es obligatorio.',
            'nombre_examen.max'      => 'El nombre del examen no debe exceder los 25 caracteres.',
            'id_carrera.required'    => 'La materia es obligatoria. Debe seleccionarse junto con su carrera.',
            'id_carrera.*'           => 'La carrera seleccionada no es válida.',
            'id_materia.required'    => 'La materia es obligatoria.',
            'id_materia.exists'      => 'La materia seleccionada no está registrada en esa carrera.',
            'id_materia.*'           => 'La materia seleccionada no es válida.',
            'categoria.in'           => 'La categoría no es válida. Valores permitidos: REGULAR, MESA.',
            'fecha.required'         => 'La fecha del examen es obligatoria.',
            'fecha.date_format'      => 'La fecha del examen debe tener el formato AAAA-MM-DD.',
            'hora_inicio.required'   => 'La hora de inicio es obligatoria.',
            'hora_inicio.date_format' => 'La hora de inicio debe tener el formato HH:MM.',
            'duracion.required'      => 'La duración del examen es obligatoria.',
            'duracion.integer'       => 'La duración debe ser un número entero de minutos.',
            'duracion.min'           => 'La duración del examen debe ser de al menos 1 minuto.',
            'duracion.max'           => 'La duración del examen debe ser menor a 24 horas.',
            'minutos_apertura.max'   => 'Los minutos de apertura no pueden superar 120.',
            'minutos_apertura.*'     => 'La apertura debe ser un número entero de minutos no negativo.',
            'ambientes.required'     => 'Debe asignar al menos un ambiente para el examen.',
            'ambientes.array'        => 'Los ambientes deben enviarse como una lista.',
            'ambientes.min'          => 'Debe asignar al menos un ambiente para el examen.',
            'ambientes.*.distinct'   => 'Un mismo ambiente no puede seleccionarse dos veces.',
            'ambientes.*.exists'     => 'Uno o más ambientes no existen en el catálogo o están inactivos.',
            'ambientes.*.*'          => 'Uno o más ambientes seleccionados no son válidos.',
            'normas.max'             => 'Las normas del examen no deben exceder los 255 caracteres.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre_examen' => 'nombre del examen',
            'id_carrera'    => 'carrera',
            'id_materia'    => 'materia',
            'categoria'     => 'categoría',
            'hora_inicio'   => 'hora de inicio',
            'duracion'      => 'duración',
            'minutos_apertura' => 'apertura del control de ingreso',
            'ambientes.*'   => 'ambiente',
            'confirmar_advertencias' => 'confirmación de advertencias',
        ];
    }
}
