<?php

namespace App\Services\Incidents;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Consultas del acceso «Reportar incidencia» (HU-042): exámenes en curso y sus estudiantes presentes. */
class InProgressIncidentWorkspaceService
{
    public const MESSAGE_NOT_IN_PROGRESS = 'Solo se pueden reportar incidencias con el examen en curso.';

    private ExamStudentWorkspaceService $workspace;

    public function __construct(ExamStudentWorkspaceService $workspace)
    {
        $this->workspace = $workspace;
    }

    public function exams(array $filters, User $actor): LengthAwarePaginator
    {
        return $this->workspace->exams(['page' => $filters['page'] ?? 1], $actor);
    }

    public function context(int $examId, array $filters, User $actor): array
    {
        $context = $this->workspace->context($examId, $filters, $actor, self::MESSAGE_NOT_IN_PROGRESS);
        $ids = $context['page']->getCollection()->pluck('id_estudiante')->all();

        $context['incident_counts'] = $ids === [] ? [] : DB::table('reporte_estudiante')
            ->where('id_examen', $examId)->where('origen', 'EN_CURSO')->whereIn('id_estudiante', $ids)
            ->selectRaw('id_estudiante, count(*) as total')->groupBy('id_estudiante')
            ->pluck('total', 'id_estudiante')->all();

        return $context;
    }
}
