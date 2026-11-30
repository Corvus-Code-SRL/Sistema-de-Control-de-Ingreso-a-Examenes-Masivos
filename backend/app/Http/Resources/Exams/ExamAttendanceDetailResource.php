<?php

namespace App\Http\Resources\Exams;

use App\Models\Exam;
use App\Models\Group;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

/** Expone las filas de seguimiento y sus metadatos dentro del alcance autorizado. */
class ExamAttendanceDetailResource extends JsonResource
{
    public function toArray($request): array
    {
        /** @var Exam $exam */
        $exam = $this->resource['exam'];

        return [
            'id_examen' => (int) $exam->id_examen,
            'nombre_examen' => $exam->nombre_examen,
            'estado' => $exam->estado,
            'ingreso_abierto_en' => $exam->ingreso_abierto_en?->toIso8601String(),
            'id_ambiente_asignado' => $exam->attendance_room_id === null ? null : (int) $exam->attendance_room_id,
            'grupos' => $this->resource['groups']->map(static fn (Group $group): array => [
                'id_grupo' => (int) $group->id_grupo,
                'num_grupo' => $group->num_grupo,
            ])->all(),
            'estudiantes' => $this->resource['students']->map(static fn (object $student): array => [
                'id_estudiante' => (int) $student->id_estudiante,
                'cod_sis' => $student->cod_sis,
                'nombre_completo' => implode(' ', array_filter([
                    $student->apellido_paterno, $student->apellido_materno, $student->nombre,
                ])),
                'carrera' => $student->id_carrera === null ? null : [
                    'id_carrera' => (int) $student->id_carrera,
                    'nombre' => $student->carrera,
                ],
                'grupo' => ['id_grupo' => (int) $student->id_grupo, 'num_grupo' => $student->num_grupo],
                'id_ambiente' => $student->id_ambiente === null ? null : (int) $student->id_ambiente,
                'ambiente' => $student->ambiente,
                'origen_ambiente' => $student->origen_ambiente,
                'estado_habilitacion' => $student->estado_habilitacion,
                'estado_ingreso' => $student->estado_ingreso,
                'hora_ingreso' => $student->hora_ingreso === null ? null : substr($student->hora_ingreso, 0, 5),
                'es_excepcional' => (bool) $student->es_excepcional,
                'expulsado_en' => $student->expulsado_en === null
                    ? null : Carbon::parse($student->expulsado_en)->utc()->toIso8601String(),
            ])->all(),
        ];
    }

    public function with($request): array
    {
        $filters = $this->resource['filters'];

        return [
            'meta' => $this->resource['pagination'] + [
                'estadisticas' => $this->resource['statistics'],
                'filtros' => [
                    'carreras' => $filters['carreras']->map(static fn (object $career): array => [
                        'id_carrera' => (int) $career->id_carrera,
                        'nombre' => $career->nombre,
                    ])->all(),
                    'ambientes' => $filters['ambientes']->map(static fn (object $room): array => [
                        'id_ambiente' => $room->id_ambiente === null ? null : (int) $room->id_ambiente,
                        'nro_aula' => $room->nro_aula ?? 'Sin ambiente asignado',
                    ])->all(),
                    'habilitaciones' => $filters['habilitaciones']->all(),
                    'estados_ingreso' => $filters['estados_ingreso']->all(),
                ],
            ],
        ];
    }
}
