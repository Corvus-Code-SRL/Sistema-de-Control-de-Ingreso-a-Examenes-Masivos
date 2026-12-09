<?php

namespace App\Services\Incidents;

use App\Models\Exam;
use App\Models\Student;
use App\Models\User;
use App\Services\EntryControl\StudentCiRegistry;
use App\Support\Database\AccentInsensitiveSearch;
use App\Support\Identity\CiFingerprint;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Exámenes en curso y estudiantes presentes que comparten incidencias y beneficios. */
class ExamStudentWorkspaceService
{
    private ExamControlAccessService $access;
    private CiFingerprint $fingerprint;
    private StudentCiRegistry $registry;

    public function __construct(
        ExamControlAccessService $access,
        CiFingerprint $fingerprint,
        StudentCiRegistry $registry
    ) {
        $this->access = $access;
        $this->fingerprint = $fingerprint;
        $this->registry = $registry;
    }

    public function exams(array $filters, User $actor): LengthAwarePaginator
    {
        return $this->access->visibleExams($actor)
            ->where('estado', Exam::EN_CURSO)
            ->orderByDesc('fecha')->orderByDesc('id_examen')
            ->paginate(20, ['examen.*'], 'page', (int) ($filters['page'] ?? 1));
    }

    public function context(int $examId, array $filters, User $actor, string $stateMessage): array
    {
        $exam = Exam::query()->with('classrooms')->findOrFail($examId);
        $scope = $this->access->roomScope($exam, $actor);
        $this->access->assertInStates($exam, [Exam::EN_CURSO], $stateMessage);

        $roomId = isset($filters['id_ambiente']) ? (int) $filters['id_ambiente'] : $scope;

        if ($roomId !== null) {
            $this->access->assertRoomAllowed($exam, $roomId, $scope);
        }

        $query = Student::query()
            ->join('examen_estudiante as ee', 'ee.id_estudiante', '=', 'estudiante.id_estudiante')
            ->join('ambiente as a', 'a.id_ambiente', '=', 'ee.id_ambiente')
            ->where('ee.id_examen', $examId)
            ->whereIn('ee.estado_ingreso', ['INGRESO', 'CON_RETRASO'])
            ->whereNull('ee.expulsado_en')
            ->select([
                'estudiante.id_estudiante', 'estudiante.cod_sis', 'estudiante.nombre',
                'estudiante.apellido_paterno', 'estudiante.apellido_materno',
                'ee.estado_ingreso', 'ee.id_ambiente', 'a.nro_aula',
            ]);

        if ($roomId !== null) {
            $query->where('ee.id_ambiente', $roomId);
        }

        if (isset($filters['id_estudiante'])) {
            $query->where('estudiante.id_estudiante', (int) $filters['id_estudiante']);
        }

        if (($filters['q'] ?? '') !== '') {
            $pattern = AccentInsensitiveSearch::pattern(AccentInsensitiveSearch::normalize($filters['q']));
            $query->where(function ($search) use ($pattern, $filters) {
                $name = "concat_ws(' ', estudiante.nombre, estudiante.apellido_paterno, estudiante.apellido_materno)";
                $search->whereRaw(AccentInsensitiveSearch::condition($name), [$pattern])
                    ->orWhereRaw(AccentInsensitiveSearch::condition('estudiante.cod_sis'), [$pattern]);

                // El CI solo coincide exacto, por huella: no se guarda en claro ni se busca por prefijo.
                $fingerprint = $this->fingerprint->ofText($filters['q']);
                if ($fingerprint !== null) {
                    $studentIds = $this->registry->studentIdsByFingerprint($fingerprint);
                    $search->orWhereIn('estudiante.id_estudiante', $studentIds);
                }
            });
        }

        $page = $query->orderBy('estudiante.apellido_paterno')->orderBy('estudiante.apellido_materno')
            ->orderBy('estudiante.nombre')->orderBy('estudiante.id_estudiante')
            ->paginate(20, ['*'], 'page', (int) ($filters['page'] ?? 1));

        return [
            'exam' => $exam,
            'room_scope' => $scope,
            'page' => $page,
            'server_time' => now('UTC')->toIso8601String(),
        ];
    }
}
