<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\StudentExam;
use App\Models\User;
use App\Services\Exams\ExamAttendanceQueryService;
use App\Support\RecordStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsExamAssistants;
use Tests\TestCase;

/** Comprueba la nómina interna por grupo de HU-066. */
class ExamAttendanceQueryServiceTest extends TestCase
{
    use AssignsIncidentRole;
    use DatabaseTransactions;
    use SeedsCollaboratorInvitations;
    use SeedsExamAssistants;

    private ExamAttendanceQueryService $query;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedExamAssistants();
        $this->query = app(ExamAttendanceQueryService::class);
    }

    public function test_roster_projects_academic_fields_and_limits_each_teacher_to_their_groups(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoAjenoId, 1);
        $studentIds = $this->studentIds($this->grupoPropioId);
        DB::table('estudiante')->where('id_estudiante', $studentIds[0])->update([
            'cod_sis' => '202600777',
            'ci' => '79900333',
            'nombre' => 'María',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'Rojas',
        ]);

        $ownerRows = $this->query->rosterByGroup(User::findOrFail($this->docenteId), $exam->id_examen)->get();
        $collaboratorRows = $this->query->rosterByGroup(User::findOrFail($this->otroDocenteId), $exam->id_examen)
            ->get();

        $this->assertEqualsCanonicalizing($studentIds, $ownerRows->pluck('id_estudiante')->all());
        $this->assertSame($this->studentIds($this->grupoAjenoId), $collaboratorRows->pluck('id_estudiante')->all());
        $this->assertSame([
            'id_estudiante' => $studentIds[0],
            'cod_sis' => '202600777',
            'nombre' => 'María',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'Rojas',
            'id_grupo' => $this->grupoPropioId,
            'num_grupo' => '1',
            'id_carrera' => $this->sistemasId,
            'carrera' => 'Ingenieria de Sistemas',
            'es_excepcional' => false,
        ], (array) $ownerRows->firstWhere('id_estudiante', $studentIds[0]));
    }

    public function test_exceptional_follows_the_associated_group_even_if_another_teacher_registered_it(): void
    {
        $exam = $this->sharedExam();
        $studentId = DB::table('estudiante')->insertGetId([
            'cod_sis' => '202600778',
            'ci' => '79900334',
            'nombre' => 'Luis',
            'apellido_paterno' => 'López',
            'estado' => RecordStatus::ACTIVE,
        ], 'id_estudiante');
        $this->offerCareerInGroup($this->grupoAjenoId, $this->informaticaId);
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'es_excepcional' => true,
            'motivo_excepcional' => 'Registro aprobado para el examen.',
            'id_usuario_docente_excepcional' => $this->docenteId,
            'id_grupo_excepcional' => $this->grupoAjenoId,
            'id_carrera_excepcional' => $this->informaticaId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::NO_INGRESO,
            'id_ambiente' => $this->aulaId,
        ]);
        $this->addMembership($studentId, $this->grupoPropioId);

        $ownerRows = $this->query->rosterByGroup(User::findOrFail($this->docenteId), $exam->id_examen)->get();
        $collaboratorRows = $this->query->rosterByGroup(User::findOrFail($this->otroDocenteId), $exam->id_examen)
            ->get();

        $this->assertNotContains($studentId, $ownerRows->pluck('id_estudiante')->all());
        $this->assertCount(1, $collaboratorRows);
        $row = $collaboratorRows->first();
        $this->assertSame($studentId, $row->id_estudiante);
        $this->assertSame($this->grupoAjenoId, $row->id_grupo);
        $this->assertSame($this->informaticaId, $row->id_carrera);
        $this->assertTrue($row->es_excepcional);
    }

    public function test_multiple_careers_do_not_multiply_enrolments_or_infer_a_missing_career(): void
    {
        $exam = $this->sharedExam();
        $this->offerCareerInGroup($this->grupoPropioId, $this->sistemasId);
        $this->offerCareerInGroup($this->grupoPropioId, $this->informaticaId);
        [$first, $second] = $this->studentIds($this->grupoPropioId);
        DB::table('grupo_estudiante')->where('id_grupo', $this->grupoPropioId)->where('id_estudiante', $first)
            ->update(['id_carrera' => $this->informaticaId]);

        $rows = $this->query->rosterByGroup(User::findOrFail($this->docenteId), $exam->id_examen)
            ->get()->keyBy('id_estudiante');

        $this->assertCount(2, $rows);
        $this->assertSame($this->informaticaId, $rows[$first]->id_carrera);
        $this->assertNull($rows[$second]->id_carrera);
        $this->assertNull($rows[$second]->carrera);
    }

    public function test_deduplication_preserves_the_group_and_career_from_the_same_membership(): void
    {
        $exam = $this->sharedExam();
        $secondGroup = DB::table('grupo')->where('id_usuario_docente', $this->docenteId)
            ->where('id_materia', $this->calculoId)->where('num_grupo', '2')->value('id_grupo');
        $exam->groups()->attach($secondGroup);
        $studentId = $this->studentIds($this->grupoPropioId)[0];
        $this->addMembership($studentId, $secondGroup, $this->informaticaId);

        $rows = $this->query->rosterByGroup(User::findOrFail($this->docenteId), $exam->id_examen)->get();

        $this->assertCount(2, $rows);
        $row = $rows->firstWhere('id_estudiante', $studentId);
        $this->assertSame($this->grupoPropioId, $row->id_grupo);
        $this->assertSame($this->sistemasId, $row->id_carrera);
    }

    public function test_assistant_base_roster_is_limited_to_the_enabling_teachers_groups(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoAjenoId, 1);
        $this->assignAuxiliarRole($this->mariaId);
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->mariaId,
            'id_usuario_docente_habilita' => $this->otroDocenteId,
            'id_ambiente' => $this->aulaId,
            'tipo' => ExamAssistant::TYPE_GROUP,
        ]);

        $rows = $this->query->rosterByGroup(User::findOrFail($this->mariaId), $exam->id_examen)->get();

        $this->assertSame($this->studentIds($this->grupoAjenoId), $rows->pluck('id_estudiante')->all());
    }

    public function test_roster_loads_all_rows_in_one_query_without_selecting_ci(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoPropioId, 8);
        $teacher = User::findOrFail($this->docenteId);

        DB::enableQueryLog();
        try {
            $rows = $this->query->rosterByGroup($teacher, $exam->id_examen)->get();
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(10, $rows);
        $rosterQueries = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, '"estudiante"')));
        $this->assertCount(1, $rosterQueries);
        $this->assertDoesNotMatchRegularExpression('/"ci"|"e"\.\*/', $rosterQueries[0]);
    }

    public function test_roster_refuses_access_without_membership_in_the_exam(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO]);
        $exam->groups()->attach($this->grupoPropioId);

        $this->expectException(AuthorizationException::class);
        $this->query->rosterByGroup(User::findOrFail($this->otroDocenteId), $exam->id_examen)->get();
    }

    private function sharedExam(): Exam
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        $exam->groups()->attach([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);

        return $exam;
    }

    private function studentIds(int $groupId): array
    {
        return DB::table('grupo_estudiante')->where('id_grupo', $groupId)
            ->orderBy('id_estudiante')->pluck('id_estudiante')->all();
    }

    private function offerCareerInGroup(int $groupId, int $careerId): void
    {
        DB::table('grupo_oferta')->insert([
            'id_grupo' => $groupId,
            'id_carrera' => $careerId,
            'id_materia' => $this->calculoId,
            'id_gestion_periodo' => $this->periodoActivoId,
        ]);
    }

    private function addMembership(int $studentId, int $groupId, ?int $careerId = null): void
    {
        DB::table('grupo_estudiante')->insert([
            'id_grupo' => $groupId,
            'id_estudiante' => $studentId,
            'id_carrera' => $careerId,
            'fecha_inscripcion' => '2026-02-15',
            'estado' => RecordStatus::ACTIVE,
        ]);
    }
}
