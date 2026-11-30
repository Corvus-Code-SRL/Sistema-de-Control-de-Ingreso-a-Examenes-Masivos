<?php

namespace App\Services\Exams;

use App\Exceptions\Exams\ExamWarningsException;
use App\Models\Classroom;
use App\Models\Exam;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Detecta los cruces de horario y de ambientes de un examen: advertencias que el docente puede confirmar,
 * ambientes ocupados por otro docente (bloqueo) y la disponibilidad de ambientes durante una ampliación.
 */
class ExamScheduleConflictService
{
    /**
     * Serializa las altas y cambios que compiten por el mismo docente o los mismos
     * ambientes, para que dos peticiones simultáneas no pasen ambas la revisión de
     * superposición.
     */
    public function lockSchedules(string $teacherId, array $classroomIds): void
    {
        DB::table('usuario')->where('id_usuario', $teacherId)->lockForUpdate()->first();

        Classroom::query()
            ->whereIn('id_ambiente', $classroomIds)
            ->orderBy('id_ambiente')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Criterios 6, 8 y 9: nombre duplicado en la fecha y superposición con otro examen
     * del docente o de un ambiente. Son advertencias: el examen se guarda si el docente
     * las confirma.
     */
    public function assertNoUnconfirmedWarnings(array $data, string $teacherId, ?int $ignoredExamId): void
    {
        $this->assertNoForeignClassroomConflicts($data, $teacherId, $ignoredExamId);

        if (! empty($data['confirmar_advertencias'])) {
            return;
        }

        $warnings = $this->detectWarnings($data, $teacherId, $ignoredExamId);

        if ($warnings !== []) {
            throw new ExamWarningsException($warnings);
        }
    }

    /**
     * Un ambiente reservado por otro docente no puede confirmarse
     * como una simple advertencia.
     */
    private function assertNoForeignClassroomConflicts(
        array $data,
        string $teacherId,
        ?int $ignoredExamId
    ): void {
        $startsAt = $this->startsAt($data);
        $endsAt = $startsAt->copy()->addMinutes((int) $data['duracion']);

        $occupied = $this->foreignClassroomOverlaps($startsAt, $endsAt, $teacherId, $data['ambientes'], $ignoredExamId)
            ->pluck('ambiente.nro_aula')->unique()->values();

        if ($occupied->isNotEmpty()) {
            throw ValidationException::withMessages([
                'ambientes' => [
                    'Los ambientes ' . $occupied->implode(', ')
                    . ' ya están reservados por otro docente en ese horario. '
                    . 'Seleccione otro ambiente u horario.',
                ],
            ]);
        }
    }

    public function assertExtensionRoomsAvailable(Exam $exam, Carbon $from, Carbon $until): void
    {
        $teacherId = (string) $exam->id_usuario_docente;
        $roomIds = $exam->classrooms()->pluck('ambiente.id_ambiente')->all();
        $this->lockSchedules($teacherId, $roomIds);

        $occupied = $this->foreignClassroomOverlaps($from, $until, $teacherId, $roomIds, $exam->id_examen)
            ->whereIn('examen.estado', [Exam::PROGRAMADO, Exam::EN_CURSO])
            ->pluck('ambiente.nro_aula')->unique()->values();

        if ($occupied->isNotEmpty()) {
            throw ValidationException::withMessages([
                'minutos_adicionales' => [
                    'Los ambientes ' . $occupied->implode(', ')
                    . ' están reservados por otro docente durante la ampliación.',
                ],
            ]);
        }
    }

    private function foreignClassroomOverlaps(
        Carbon $from,
        Carbon $until,
        string $teacherId,
        array $roomIds,
        ?int $ignoredExamId
    ): Builder {
        return $this->overlapping($from, $until, $ignoredExamId)
            ->join(
                'examen_ambiente',
                'examen_ambiente.id_examen',
                '=',
                'examen.id_examen'
            )
            ->join(
                'ambiente',
                'ambiente.id_ambiente',
                '=',
                'examen_ambiente.id_ambiente'
            )
            ->where('examen.id_usuario_docente', '<>', $teacherId)
            ->whereIn('examen_ambiente.id_ambiente', $roomIds)
            ->orderBy('ambiente.nro_aula');
    }

    private function detectWarnings(array $data, string $teacherId, ?int $ignoredExamId): array
    {
        $startsAt = $this->startsAt($data);
        $endsAt = $startsAt->copy()->addMinutes((int) $data['duracion']);

        $warnings = [];

        $sameName = $this->activeExams($ignoredExamId)
            ->where('id_usuario_docente', $teacherId)
            ->whereDate('fecha', $data['fecha'])
            ->whereRaw('lower(nombre_examen) = lower(?)', [$data['nombre_examen']])
            ->exists();

        if ($sameName) {
            $warnings['nombre_duplicado'] = [
                "Ya tiene un examen llamado «{$data['nombre_examen']}» en la misma fecha.",
            ];
        }

        $teacherOverlaps = $this->overlapping($startsAt, $endsAt, $ignoredExamId)
            ->where('id_usuario_docente', $teacherId)
            ->orderBy('fecha')
            ->orderBy('hora_inicio')
            ->pluck('nombre_examen');

        if ($teacherOverlaps->isNotEmpty()) {
            $warnings['superposicion_horario'] = $teacherOverlaps
                ->map(fn (string $name) => "Ya tiene el examen «{$name}» en un horario que se superpone.")
                ->all();
        }

        $classroomOverlaps = $this->overlapping($startsAt, $endsAt, $ignoredExamId)
            ->join('examen_ambiente', 'examen_ambiente.id_examen', '=', 'examen.id_examen')
            ->join('ambiente', 'ambiente.id_ambiente', '=', 'examen_ambiente.id_ambiente')
            ->where('examen.id_usuario_docente', $teacherId)
            ->whereIn('examen_ambiente.id_ambiente', $data['ambientes'])
            ->orderBy('ambiente.nro_aula')
            ->get(['ambiente.nro_aula', 'examen.nombre_examen']);

        if ($classroomOverlaps->isNotEmpty()) {
            $warnings['superposicion_ambiente'] = $classroomOverlaps
                ->map(fn ($row) => "El ambiente {$row->nro_aula} ya está reservado para "
                    . "«{$row->nombre_examen}» en ese horario.")
                ->all();
        }

        if ($ignoredExamId === null) {
            $totalStudents = DB::table('grupo_estudiante')
                ->whereIn('id_grupo', $data['grupos'])
                ->count();

            $totalCapacity = Classroom::query()
                ->whereIn('id_ambiente', $data['ambientes'])
                ->sum('capacidad');

            if ($totalCapacity < $totalStudents) {
                $warnings['capacidad_insuficiente'] = [
                    "La capacidad ({$totalCapacity}) es menor que los estudiantes de los grupos ({$totalStudents})",
                ];
            }
        }

        return $warnings;
    }

    /**
     * Exámenes cuyo intervalo [inicio, fin) se cruza con el dado.
     *
     * Se compara fecha + hora como timestamp, no la hora sola: así un examen de 23:00
     * a 01:00 choca con otro a las 00:30 del día siguiente. Como ninguno dura un día,
     * basta buscar desde la víspera del inicio hasta la fecha del fin.
     */
    private function overlapping(Carbon $startsAt, Carbon $endsAt, ?int $ignoredExamId): Builder
    {
        return $this->activeExams($ignoredExamId)
            ->whereBetween('examen.fecha', [
                $startsAt->copy()->subDay()->toDateString(),
                $endsAt->toDateString(),
            ])
            ->whereRaw('(examen.fecha + examen.hora_inicio) < ?::timestamp', [$endsAt->format('Y-m-d H:i:s')])
            ->whereRaw(
                '(' . ExamTimingService::EFFECTIVE_END_SQL . ') > ?::timestamp',
                [$startsAt->format('Y-m-d H:i:s')]
            );
    }

    /** Un examen cancelado ya no ocupa horario ni ambientes. */
    private function activeExams(?int $ignoredExamId): Builder
    {
        return Exam::query()
            ->where('examen.estado', '<>', Exam::CANCELADO)
            ->when($ignoredExamId !== null, function (Builder $query) use ($ignoredExamId) {
                $query->where('examen.id_examen', '<>', $ignoredExamId);
            });
    }

    public function startsAt(array $data): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $data['fecha'] . ' ' . $data['hora_inicio']);
    }
}
