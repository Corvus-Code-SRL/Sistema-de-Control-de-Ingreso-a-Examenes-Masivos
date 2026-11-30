<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\StudentExam;
use App\Models\User;
use App\Services\Exams\Distribution\DistributionRosterQuery;
use App\Services\Exams\Distribution\RoomDistributionReader;
use App\Support\Database\AccentInsensitiveSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ExamCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Consulta las tarjetas y la nómina de seguimiento dentro del alcance autorizado. */
class ExamAttendanceQueryService
{
    public const UNASSIGNED_ROOM_FILTER = 'sin_asignar';

    public function __construct(
        private ExamAttendanceAccess $access,
        private RoomDistributionReader $distribution,
        private DistributionRosterQuery $distributionRoster
    ) {
    }

    /** @return ExamCollection<int, Exam> */
    public function listAvailable(User $actor): ExamCollection
    {
        $scope = $this->access->eligibleExams($actor);
        $exams = (clone $scope)->with('subject:id_materia,nombre,codigo')
            ->orderBy('examen.fecha')
            ->orderBy('examen.hora_inicio')
            ->orderBy('examen.id_examen')
            ->get();

        if ($exams->isEmpty()) {
            return $exams;
        }

        $groups = $this->groupsInScope($scope)->orderBy('g.num_grupo')->orderBy('g.id_grupo')
            ->get()->groupBy('id_examen');
        $rooms = $this->roomsByExam($scope, $exams);

        foreach ($exams as $exam) {
            $exam->setRelation('attendanceGroups', $groups->get($exam->id_examen, collect()));
            $exam->setRelation('attendanceRooms', $rooms->get($exam->id_examen, collect()));
        }

        return $exams;
    }

    public function roster(User $actor, int $examId): QueryBuilder
    {
        return $this->withStudentDetails($this->authorizedRoster($this->access->forExam($actor, $examId)));
    }

    public function detail(User $actor, int $examId, array $filters): array
    {
        return DB::transaction(function () use ($actor, $examId, $filters): array {
            // La página y sus metadatos deben leer los mismos registros durante la petición.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            $exam = $this->access->forExam($actor, $examId);
            $authorized = $this->authorizedRoster($exam);
            $matching = $this->applyFilters($this->withStudentDetails(clone $authorized), $filters);
            $perPage = (int) config('sciem.seguimiento_ingreso.por_pagina');
            $total = $matching->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min((int) ($filters['page'] ?? 1), $lastPage);

            return [
                'exam' => $exam,
                'groups' => $this->access->groupsFor($exam)->orderBy('grupo.num_grupo')->orderBy('grupo.id_grupo')
                    ->get(['grupo.id_grupo', 'grupo.num_grupo']),
                'students' => $matching->orderBy('e.apellido_paterno')->orderBy('e.apellido_materno')
                    ->orderBy('e.nombre')->orderBy('e.id_estudiante')->forPage($page, $perPage)->get(),
                'statistics' => $this->totals(clone $authorized),
                'filters' => $this->filterOptions($authorized),
                'pagination' => [
                    'current_page' => $page,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                ],
            ];
        });
    }

    private function withStudentDetails(QueryBuilder $roster): QueryBuilder
    {
        return $roster
            ->join('estudiante as e', 'e.id_estudiante', '=', 'nomina.id_estudiante')
            ->leftJoin('carrera as c', 'c.id_carrera', '=', 'nomina.id_carrera')
            ->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'nomina.id_ambiente')
            ->select([
                'e.id_estudiante',
                'e.cod_sis',
                'e.nombre',
                'e.apellido_paterno',
                'e.apellido_materno',
                'nomina.id_grupo',
                'nomina.num_grupo',
                'nomina.id_carrera',
                'c.nombre as carrera',
                'nomina.es_excepcional',
                'nomina.id_ambiente',
                'a.nro_aula as ambiente',
                'nomina.origen_ambiente',
                'nomina.estado_habilitacion',
                'nomina.habilitado',
                'nomina.estado_ingreso',
                'nomina.hora_ingreso',
                'nomina.expulsado_en',
            ]);
    }

    /** @return array{total:int, habilitados:int, no_habilitados:int, a_tiempo:int, con_retraso:int, pendientes:int} */
    public function statistics(User $actor, int $examId): array
    {
        return $this->totals($this->authorizedRoster($this->access->forExam($actor, $examId)));
    }

    private function totals(QueryBuilder $roster): array
    {
        $counts = $roster->selectRaw(<<<'SQL'
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE nomina.habilitado) AS habilitados,
            COUNT(*) FILTER (WHERE NOT nomina.habilitado) AS no_habilitados,
            COUNT(*) FILTER (WHERE nomina.estado_ingreso = ?) AS a_tiempo,
            COUNT(*) FILTER (WHERE nomina.estado_ingreso = ?) AS con_retraso,
            COUNT(*) FILTER (WHERE nomina.estado_ingreso = ?) AS pendientes
            SQL, ['A_TIEMPO', 'CON_RETRASO', 'PENDIENTE'])->first();

        return array_map('intval', (array) $counts);
    }

    private function applyFilters(QueryBuilder $roster, array $filters): QueryBuilder
    {
        $columns = [
            'carrera' => 'nomina.id_carrera',
            'ambiente' => 'nomina.id_ambiente',
            'habilitacion' => 'nomina.estado_habilitacion',
            'estado_ingreso' => 'nomina.estado_ingreso',
        ];
        foreach ($columns as $filter => $column) {
            $value = $filters[$filter] ?? null;
            if ($filter === 'ambiente' && $value === self::UNASSIGNED_ROOM_FILTER) {
                $roster->whereNull($column);
            } elseif ($value !== null) {
                $roster->where($column, $value);
            }
        }

        $studentType = $filters['tipo_estudiante'] ?? null;
        if ($studentType !== null) {
            $roster->where('nomina.es_excepcional', $studentType === 'excepcional');
        }

        $identity = "concat_ws(' ', e.nombre, e.apellido_paterno, e.apellido_materno, e.cod_sis)";
        $terms = preg_split('/\s+/u', AccentInsensitiveSearch::normalize($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($terms ?: [] as $term) {
            $roster->whereRaw(AccentInsensitiveSearch::condition($identity), [AccentInsensitiveSearch::pattern($term)]);
        }

        return $roster;
    }

    private function filterOptions(QueryBuilder $roster): array
    {
        $careers = (clone $roster)->join('carrera as c', 'c.id_carrera', '=', 'nomina.id_carrera')
            ->distinct()->orderBy('c.nombre')->orderBy('c.id_carrera')->get(['c.id_carrera', 'c.nombre']);
        $rooms = (clone $roster)->leftJoin('ambiente as a', 'a.id_ambiente', '=', 'nomina.id_ambiente')
            ->distinct()->orderBy('a.nro_aula')->orderBy('nomina.id_ambiente')
            ->get(['nomina.id_ambiente', 'a.nro_aula']);
        $states = (clone $roster)->distinct()->get(['nomina.estado_habilitacion', 'nomina.estado_ingreso']);

        return [
            'carreras' => $careers,
            'ambientes' => $rooms,
            'habilitaciones' => $states->pluck('estado_habilitacion')->unique()->sort()->values(),
            'estados_ingreso' => $states->pluck('estado_ingreso')->unique()->sort()->values(),
        ];
    }

    private function authorizedRoster(Exam $exam): QueryBuilder
    {
        $groups = $this->access->groupsFor($exam)
            ->select(['grupo_examen.id_examen', 'grupo.id_grupo', 'grupo.num_grupo', 'grupo.id_carrera'])
            ->toBase();
        $exams = new ExamCollection([$exam]);
        $resolved = $this->resolveAttendance($this->memberships($groups), $exams);
        $roster = DB::query()->fromSub($resolved, 'nomina');

        if ($exam->attendance_room_id !== null) {
            $roster->where('nomina.id_ambiente', $exam->attendance_room_id);
        }

        return $roster;
    }

    private function memberships(QueryBuilder $groups): QueryBuilder
    {
        $exceptional = DB::query()->fromSub($groups, 'g')
            ->join('examen_estudiante as ee', function (JoinClause $join): void {
                $join->on('ee.id_examen', '=', 'g.id_examen')->on('ee.id_grupo_excepcional', '=', 'g.id_grupo');
            })
            ->where('ee.es_excepcional', true)
            ->select(['g.id_examen', 'ee.id_estudiante', 'g.id_grupo', 'g.num_grupo'])
            ->addSelect('ee.id_carrera_excepcional as id_carrera')
            ->selectRaw('TRUE AS es_excepcional');

        return $this->regularMemberships($groups)->unionAll($exceptional);
    }

    private function regularMemberships(QueryBuilder $groups): QueryBuilder
    {
        // Solo se respalda con la carrera del grupo si este tiene una única carrera.
        $career = <<<'SQL'
            COALESCE(ge.id_carrera, CASE WHEN NOT EXISTS (
                SELECT 1 FROM grupo_oferta go
                WHERE go.id_grupo = g.id_grupo AND go.id_carrera <> g.id_carrera
            ) THEN g.id_carrera END) AS id_carrera
            SQL;

        return DB::query()->fromSub($groups, 'g')
            ->join('grupo_estudiante as ge', 'ge.id_grupo', '=', 'g.id_grupo')
            ->whereNotExists(function (QueryBuilder $exceptional): void {
                $exceptional->selectRaw('1')->from('examen_estudiante as ee')
                    ->whereColumn('ee.id_examen', 'g.id_examen')
                    ->whereColumn('ee.id_estudiante', 'ge.id_estudiante')
                    ->where('ee.es_excepcional', true);
            })
            // Una sola fila por estudiante, con grupo y carrera de la misma inscripción.
            ->selectRaw('DISTINCT ON (g.id_examen, ge.id_estudiante) g.id_examen, ge.id_estudiante')
            ->addSelect(['g.id_grupo', 'g.num_grupo'])
            ->selectRaw($career)
            ->selectRaw('FALSE AS es_excepcional')
            ->orderBy('g.id_examen')
            ->orderBy('ge.id_estudiante')
            ->orderBy('g.id_grupo');
    }

    private function groupsInScope(Builder $scope): QueryBuilder
    {
        return DB::query()->fromSub($scope, 'alcance')
            ->join('grupo_examen as gx', 'gx.id_examen', '=', 'alcance.id_examen')
            ->join('grupo as g', 'g.id_grupo', '=', 'gx.id_grupo')
            ->whereColumn('g.id_usuario_docente', 'alcance.attendance_teacher_id')
            ->select(['gx.id_examen', 'g.id_grupo', 'g.num_grupo', 'g.id_carrera']);
    }

    private function roomsByExam(Builder $scope, ExamCollection $exams): Collection
    {
        $rooms = DB::query()->fromSub($scope, 'alcance')
            ->join('examen_ambiente as ea', 'ea.id_examen', '=', 'alcance.id_examen')
            ->join('ambiente as a', 'a.id_ambiente', '=', 'ea.id_ambiente');

        if ($exams->first()->attendance_room_id !== null) {
            $rooms->whereColumn('ea.id_ambiente', 'alcance.attendance_room_id');
        } else {
            $resolved = $this->resolveAttendance($this->memberships($this->groupsInScope($scope)), $exams);
            $rooms->where(function (QueryBuilder $available) use ($resolved): void {
                $available->whereNotExists(function (QueryBuilder $other): void {
                    $other->selectRaw('1')->from('examen_ambiente as otro')
                        ->whereColumn('otro.id_examen', 'ea.id_examen')
                        ->whereColumn('otro.id_ambiente', '<>', 'ea.id_ambiente');
                })->orWhereExists(function (QueryBuilder $attendance) use ($resolved): void {
                    $attendance->selectRaw('1')->fromSub($resolved, 'nomina')
                        ->whereColumn('nomina.id_examen', 'ea.id_examen')
                        ->whereColumn('nomina.id_ambiente', 'ea.id_ambiente');
                });
            });
        }

        return $rooms
            ->orderBy('a.nro_aula')
            ->orderBy('a.id_ambiente')
            ->get(['ea.id_examen', 'a.id_ambiente', 'a.nro_aula'])
            ->groupBy('id_examen');
    }

    private function resolveAttendance(QueryBuilder $memberships, ExamCollection $exams): QueryBuilder
    {
        $confirmed = [StudentExam::INGRESO, StudentExam::CON_RETRASO];
        $onlyRooms = DB::table('examen_ambiente')
            ->whereIn('id_examen', $exams->modelKeys())
            ->selectRaw('id_examen, MIN(id_ambiente) AS id_ambiente')
            ->groupBy('id_examen')->havingRaw('COUNT(*) = 1');

        return DB::query()->fromSub($memberships, 'nomina')
            ->leftJoin('examen_estudiante as ee', function (JoinClause $join): void {
                $join->on('ee.id_examen', '=', 'nomina.id_examen')
                    ->on('ee.id_estudiante', '=', 'nomina.id_estudiante')
                    ->on('ee.id_grupo_efectivo', '=', 'nomina.id_grupo');
            })
            ->leftJoinSub($this->plannedRooms($exams), 'plan', function (JoinClause $join): void {
                $join->on('plan.id_examen', '=', 'nomina.id_examen')
                    ->on('plan.id_estudiante', '=', 'nomina.id_estudiante')
                    ->where('nomina.es_excepcional', false);
            })
            ->leftJoinSub($onlyRooms, 'unico', 'unico.id_examen', '=', 'nomina.id_examen')
            ->select('nomina.*')
            ->addSelect(['ee.hora_ingreso', 'ee.expulsado_en'])
            ->selectRaw(<<<'SQL'
                CASE WHEN ee.estado_habilitacion = ? THEN 'CASO_ESPECIAL'
                    ELSE COALESCE(ee.estado_habilitacion::text, ?)
                END AS estado_habilitacion
                SQL, [StudentExam::CASO_ESPECIAL, StudentExam::HABILITADO])
            ->selectRaw('COALESCE(ee.estado_habilitacion IN (?, ?), TRUE) AS habilitado', [
                StudentExam::HABILITADO,
                StudentExam::CASO_ESPECIAL,
            ])
            ->selectRaw(<<<'SQL'
                CASE
                    WHEN ee.estado_ingreso = ? THEN 'A_TIEMPO'
                    WHEN ee.estado_ingreso = ? THEN 'CON_RETRASO'
                    WHEN ee.estado_habilitacion = ? THEN 'NO_APLICA'
                    ELSE 'PENDIENTE'
                END AS estado_ingreso
                SQL, [StudentExam::INGRESO, StudentExam::CON_RETRASO, 'NO_HABILITADO'])
            ->selectRaw(
                'COALESCE(CASE WHEN ee.estado_ingreso IN (?, ?) OR nomina.es_excepcional THEN ee.id_ambiente END, '
                    . 'plan.id_ambiente, unico.id_ambiente) AS id_ambiente',
                $confirmed
            )
            ->selectRaw(<<<'SQL'
                CASE
                    WHEN ee.id_ambiente IS NOT NULL AND ee.estado_ingreso IN (?, ?) THEN 'real'
                    WHEN ee.id_ambiente IS NOT NULL AND nomina.es_excepcional THEN 'excepcional'
                    WHEN plan.id_ambiente IS NOT NULL THEN 'planificado'
                    WHEN unico.id_ambiente IS NOT NULL THEN 'disponible'
                END AS origen_ambiente
                SQL, $confirmed);
    }

    private function plannedRooms(ExamCollection $exams): QueryBuilder
    {
        $eligibleIds = $exams->whereNull('distribucion_suspendida_en')->modelKeys();
        $assignments = [];

        foreach ($this->distributionRoster->examsWithDistribution($eligibleIds) as $examId) {
            foreach ($this->distribution->assignedRooms($examId) as $studentId => $room) {
                $assignments[] = [
                    'id_examen' => $examId,
                    'id_estudiante' => $studentId,
                    'id_ambiente' => $room['id_ambiente'],
                ];
            }
        }

        // El lector oficial reconcilia el plan por examen; a la consulta solo pasan los identificadores.
        return DB::query()->fromRaw(
            'jsonb_to_recordset(CAST(? AS jsonb)) '
                . 'AS asignados(id_examen integer, id_estudiante integer, id_ambiente integer)',
            [json_encode($assignments, JSON_THROW_ON_ERROR)]
        );
    }
}
