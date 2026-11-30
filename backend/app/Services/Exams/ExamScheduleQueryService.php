<?php

namespace App\Services\Exams;

use App\Models\Exam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Consulta liviana de horarios oficiales: solo los exámenes abiertos o recién finalizados, sin nómina ni grupos.
 * Alimenta el sondeo de las pantallas de finalización, que no necesitan el listado completo.
 */
class ExamScheduleQueryService
{
    public const OPEN_STATES = [Exam::PROGRAMADO, Exam::EN_CURSO];

    private ExamCollaboratorService $collaborators;

    public function __construct(ExamCollaboratorService $collaborators)
    {
        $this->collaborators = $collaborators;
    }

    /** Horarios de los exámenes que el docente crea o en los que colabora, del más próximo al más lejano. */
    public function listForTeacher(string $teacherId): Collection
    {
        $query = Exam::query()
            ->with(['subject:id_materia,nombre', 'career:id_carrera,nombre', 'groups'])
            ->where(fn (Builder $taught) => $this->collaborators->whereTaughtBy($taught, $teacherId));

        return $this->whereOpenOrRecentlyFinished($query)
            ->orderBy('examen.fecha')
            ->orderBy('examen.hora_inicio')
            ->orderBy('examen.id_examen')
            ->get();
    }

    /**
     * Limita la consulta a los exámenes abiertos y a los finalizados dentro de la ventana de
     * `sciem.examen_horario.reciente_finalizado_horas`, para que una pantalla abierta alcance a ver el cierre.
     * La consulta debe incluir la tabla `examen`.
     */
    public function whereOpenOrRecentlyFinished(Builder $query): Builder
    {
        $since = now('UTC')->subHours((int) config('sciem.examen_horario.reciente_finalizado_horas'));

        return $query->where(function (Builder $window) use ($since): void {
            $window->whereIn('examen.estado', self::OPEN_STATES)
                ->orWhere(fn (Builder $closed) => $closed->where('examen.estado', Exam::FINALIZADO)
                    ->where('examen.fin_real_en', '>=', $since->toIso8601String()));
        });
    }
}
