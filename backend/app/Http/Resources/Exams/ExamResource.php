<?php

namespace App\Http\Resources\Exams;

use App\Services\EntryControl\CloseOrdinaryEntryService;

/**
 * Examen con su par materia-carrera, su estado y el docente que lo creó.
 *
 * `es_creador` distingue al creador, que administra el examen, de un colaborador (HU-027), que solo lo ve y
 * lo controla: la interfaz oculta con él las acciones que el servidor responde con 403.
 */
class ExamResource extends ExamScheduleResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
            'hora_inicio'        => $this->formatTime($this->hora_inicio),
            'hora_fin'           => $this->formatTime($this->hora_fin),
            'duracion'           => $this->duracion,
            'minutos_apertura'   => $this->minutos_apertura,
            'normas'             => $this->normas,
            'ingreso_abierto_en' => $this->ingreso_abierto_en ? $this->ingreso_abierto_en->toIso8601String() : null,
            'ingreso_ordinario_cerrado_en' => $this->ingreso_ordinario_cerrado_en
                ? $this->ingreso_ordinario_cerrado_en->toIso8601String()
                : null,
            'control_ingreso_abierto' => CloseOrdinaryEntryService::isOpen($this->resource),
            'id_tipo_examen'     => $this->id_tipo_examen,
            'id_carrera'         => $this->id_carrera,
            'id_materia'         => $this->id_materia,
            'id_usuario_docente' => $this->id_usuario_docente,
            'es_creador'         => (string) $this->id_usuario_docente === (string) optional($request->user())->id_usuario,

            'tipo_examen' => $this->whenLoaded('examType', fn () => [
                'id_tipo_examen' => $this->examType->id_tipo_examen,
                'nombre'         => $this->examType->nombre,
                'categoria'      => $this->examType->categoria,
            ]),

            'materia' => $this->whenLoaded('subject', fn () => [
                'id_materia' => $this->subject->id_materia,
                'nombre'     => $this->subject->nombre,
                'codigo'     => $this->subject->codigo,
            ]),

            'carrera' => $this->whenLoaded('career', fn () => [
                'id_carrera' => $this->career->id_carrera,
                'nombre'     => $this->career->nombre,
            ]),

            'ambientes' => ClassroomResource::collection($this->whenLoaded('classrooms')),
            'grupos' => GroupResource::collection($this->whenLoaded('groups')),
        ];
    }
}
