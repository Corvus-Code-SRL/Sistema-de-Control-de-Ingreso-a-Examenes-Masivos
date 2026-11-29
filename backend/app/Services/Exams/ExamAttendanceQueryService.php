<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\StudentExam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ExamCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Consulta las tarjetas y la nómina base por grupo para el seguimiento de ingreso. */
class ExamAttendanceQueryService
{
    public function __construct(private ExamAttendanceAccess $access)
    {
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

        $groups = $this->groupsByExam($scope);
        $rooms = $this->roomsByExam($scope);

        foreach ($exams as $exam) {
            $exam->setRelation('attendanceGroups', $groups->get($exam->id_examen, collect()));
            $exam->setRelation('attendanceRooms', $rooms->get($exam->id_examen, collect()));
        }

        return $exams;
    }

    /** Nómina interna por grupo. La consulta del auxiliar aún debe restringirse por ambiente. */
    public function rosterByGroup(User $actor, int $examId): QueryBuilder
    {
        $exam = $this->access->forExam($actor, $examId);
        $groups = $this->access->groupsFor($exam)
            ->select(['grupo.id_grupo', 'grupo.num_grupo', 'grupo.id_carrera'])
            ->toBase();
        $regular = $this->regularMemberships($groups, $examId);
        $exceptional = DB::query()->fromSub($groups, 'g')
            ->join('examen_estudiante as ee', 'ee.id_grupo_excepcional', '=', 'g.id_grupo')
            ->where('ee.id_examen', $examId)
            ->where('ee.es_excepcional', true)
            ->select(['ee.id_estudiante', 'g.id_grupo', 'g.num_grupo', 'ee.id_carrera_excepcional as id_carrera'])
            ->selectRaw('TRUE AS es_excepcional');

        return DB::query()->fromSub($regular->unionAll($exceptional), 'nomina')
            ->join('estudiante as e', 'e.id_estudiante', '=', 'nomina.id_estudiante')
            ->leftJoin('carrera as c', 'c.id_carrera', '=', 'nomina.id_carrera')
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
            ]);
    }

    private function regularMemberships(QueryBuilder $groups, int $examId): QueryBuilder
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
            ->whereNotExists(function (QueryBuilder $exceptional) use ($examId): void {
                $exceptional->selectRaw('1')->from('examen_estudiante as ee')
                    ->where('ee.id_examen', $examId)
                    ->whereColumn('ee.id_estudiante', 'ge.id_estudiante')
                    ->where('ee.es_excepcional', true);
            })
            // Una sola fila por estudiante, con grupo y carrera de la misma inscripción.
            ->selectRaw('DISTINCT ON (ge.id_estudiante) ge.id_estudiante, g.id_grupo, g.num_grupo')
            ->selectRaw($career)
            ->selectRaw('FALSE AS es_excepcional')
            ->orderBy('ge.id_estudiante')
            ->orderBy('g.id_grupo');
    }

    private function groupsByExam(Builder $scope): Collection
    {
        return DB::query()->fromSub($scope, 'alcance')
            ->join('grupo_examen as gx', 'gx.id_examen', '=', 'alcance.id_examen')
            ->join('grupo as g', 'g.id_grupo', '=', 'gx.id_grupo')
            ->whereColumn('g.id_usuario_docente', 'alcance.attendance_teacher_id')
            ->orderBy('g.num_grupo')
            ->orderBy('g.id_grupo')
            ->get(['gx.id_examen', 'g.id_grupo', 'g.num_grupo'])
            ->groupBy('id_examen');
    }

    private function roomsByExam(Builder $scope): Collection
    {
        return DB::query()->fromSub($scope, 'alcance')
            ->join('examen_ambiente as ea', 'ea.id_examen', '=', 'alcance.id_examen')
            ->join('ambiente as a', 'a.id_ambiente', '=', 'ea.id_ambiente')
            ->where(function (QueryBuilder $rooms): void {
                $rooms->whereColumn('ea.id_ambiente', 'alcance.attendance_room_id')
                    ->orWhere(function (QueryBuilder $teacherRooms): void {
                        $teacherRooms->whereNull('alcance.attendance_room_id')
                            ->where(fn (QueryBuilder $available) => $this->constrainTeacherRooms($available));
                    });
            })
            ->orderBy('a.nro_aula')
            ->orderBy('a.id_ambiente')
            ->get(['ea.id_examen', 'a.id_ambiente', 'a.nro_aula'])
            ->groupBy('id_examen');
    }

    /** El docente ve un ambiente único disponible o los vinculados a sus grupos por registros oficiales. */
    private function constrainTeacherRooms(QueryBuilder $rooms): void
    {
        $rooms->whereNotExists(function (QueryBuilder $other): void {
            $other->selectRaw('1')->from('examen_ambiente as otro')
                ->whereColumn('otro.id_examen', 'ea.id_examen')
                ->whereColumn('otro.id_ambiente', '<>', 'ea.id_ambiente');
        })->orWhereExists(function (QueryBuilder $attendance): void {
            $attendance->selectRaw('1')->from('examen_estudiante as ee')
                ->join('grupo as g', 'g.id_grupo', '=', 'ee.id_grupo_efectivo')
                ->whereColumn('ee.id_examen', 'ea.id_examen')
                ->whereColumn('ee.id_ambiente', 'ea.id_ambiente')
                ->whereColumn('g.id_usuario_docente', 'alcance.attendance_teacher_id')
                ->where(function (QueryBuilder $registered): void {
                    $registered->whereIn('ee.estado_ingreso', [StudentExam::INGRESO, StudentExam::CON_RETRASO])
                        ->orWhere('ee.es_excepcional', true);
                });
        });
    }
}
