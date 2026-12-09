<?php

namespace App\Services\Incidents;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Consultas del acceso «Registrar estudiante con beneficio»: estudiantes presentes y su beneficio, si lo tienen. */
class StudentBenefitWorkspaceService
{
    public function __construct(private ExamStudentWorkspaceService $workspace)
    {
    }

    public function exams(array $filters, User $actor): LengthAwarePaginator
    {
        return $this->workspace->exams(['page' => $filters['page'] ?? 1], $actor);
    }

    public function context(int $examId, array $filters, User $actor): array
    {
        $context = $this->workspace->context($examId, $filters, $actor, StudentBenefitService::MESSAGE_NOT_IN_PROGRESS);
        $ids = $context['page']->getCollection()->pluck('id_estudiante')->all();

        $context['benefits'] = $ids === [] ? [] : DB::table('estudiante_beneficio as b')
            ->join('usuario as u', 'u.id_usuario', '=', 'b.id_usuario_otorgante')
            ->where('b.id_examen', $examId)->whereIn('b.id_estudiante', $ids)
            ->get(['b.id_estudiante', 'b.registrado_en', 'u.nombre', 'u.apellido_paterno', 'u.apellido_materno'])
            ->keyBy('id_estudiante')
            ->map(fn ($row) => [
                'registrado_en' => $row->registrado_en,
                'otorgante' => trim(implode(' ', array_filter([
                    $row->nombre, $row->apellido_paterno, $row->apellido_materno,
                ]))),
            ])->all();

        return $context;
    }
}
