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

/** Comprueba la nómina, los ambientes, los estados y las estadísticas de HU-066. */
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

    public function test_roster_projects_academic_fields_and_gives_every_teacher_all_groups(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoAjenoId, 1);
        $studentIds = $this->studentIds($this->grupoPropioId);
        DB::table('estudiante')->where('id_estudiante', $studentIds[0])->update([
            'cod_sis' => '202600777',
            'ci_hmac' => $this->ciHash('79900333'),
            'nombre' => 'María',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'Rojas',
        ]);

        $ownerRows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)->get();
        $collaboratorRows = $this->query->roster(User::findOrFail($this->otroDocenteId), $exam->id_examen)
            ->get();

        $everyone = array_merge($studentIds, $this->studentIds($this->grupoAjenoId));
        $this->assertEqualsCanonicalizing($everyone, $ownerRows->pluck('id_estudiante')->all());
        $this->assertEqualsCanonicalizing($everyone, $collaboratorRows->pluck('id_estudiante')->all());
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
            'id_ambiente' => $this->aulaId,
            'ambiente' => '691A',
            'origen_ambiente' => 'disponible',
            'estado_habilitacion' => StudentExam::HABILITADO,
            'habilitado' => true,
            'estado_ingreso' => 'PENDIENTE',
            'hora_ingreso' => null,
            'expulsado_en' => null,
        ], (array) $ownerRows->firstWhere('id_estudiante', $studentIds[0]));
    }

    public function test_exceptional_follows_the_associated_group_even_if_another_teacher_registered_it(): void
    {
        $exam = $this->sharedExam();
        $studentId = DB::table('estudiante')->insertGetId([
            'cod_sis' => '202600778',
            'ci_hmac' => $this->ciHash('79900334'),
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

        $ownerRows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)->get();
        $collaboratorRows = $this->query->roster(User::findOrFail($this->otroDocenteId), $exam->id_examen)
            ->get();

        $this->assertCount(1, $ownerRows->where('id_estudiante', $studentId));
        $this->assertCount(1, $collaboratorRows->where('id_estudiante', $studentId));
        $row = $ownerRows->firstWhere('id_estudiante', $studentId);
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

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)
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

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)->get();

        $this->assertCount(2, $rows);
        $row = $rows->firstWhere('id_estudiante', $studentId);
        $this->assertSame($this->grupoPropioId, $row->id_grupo);
        $this->assertSame($this->sistemasId, $row->id_carrera);
    }

    public function test_single_room_includes_ineligible_students_of_every_group(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoAjenoId, 1);
        $studentId = $this->studentIds($this->grupoAjenoId)[0];
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_grupo' => $this->grupoAjenoId,
            'estado_habilitacion' => 'NO_HABILITADO',
            'estado_ingreso' => StudentExam::NO_INGRESO,
        ]);
        $assistant = $this->assistantInRoom($exam, $this->otroDocenteId, $this->aulaId);

        $rows = $this->query->roster($assistant, $exam->id_examen)->get()->keyBy('id_estudiante');

        $this->assertCount(3, $rows);
        $this->assertSame($this->aulaId, $rows[$studentId]->id_ambiente);
        $this->assertSame('disponible', $rows[$studentId]->origen_ambiente);
        $this->assertDatabaseCount('distribucion_ambiente', 0);
    }

    public function test_real_room_and_exceptional_room_take_priority_over_live_distribution(): void
    {
        $exam = $this->sharedExam();
        $exam->classrooms()->attach($this->otraAulaId);
        $this->enrollStudents($this->grupoPropioId, 1);
        [$transferred, $planned, $pending] = $this->studentIds($this->grupoPropioId);
        $exceptional = $this->registerExceptionalInRoom($exam, $this->otraAulaId);
        $this->planRoom($exam, $transferred, $this->aulaId);
        $this->planRoom($exam, $planned, $this->aulaId);
        $this->planRoom($exam, $exceptional, $this->aulaId);
        $this->registerEntry($exam, $transferred, $this->grupoPropioId, $this->aulaId);
        DB::table('examen_estudiante')->where('id_examen', $exam->id_examen)->where('id_estudiante', $transferred)
            ->update(['id_ambiente' => $this->otraAulaId]);

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)
            ->get()->keyBy('id_estudiante');

        $this->assertCount(4, $rows);
        $this->assertSame($this->otraAulaId, $rows[$transferred]->id_ambiente);
        $this->assertSame('real', $rows[$transferred]->origen_ambiente);
        $this->assertSame($this->otraAulaId, $rows[$exceptional]->id_ambiente);
        $this->assertSame('excepcional', $rows[$exceptional]->origen_ambiente);
        $this->assertSame($this->aulaId, $rows[$planned]->id_ambiente);
        $this->assertSame('planificado', $rows[$planned]->origen_ambiente);
        $this->assertNull($rows[$pending]->id_ambiente);
        $this->assertNull($rows[$pending]->origen_ambiente);
        $this->assertDatabaseHas('distribucion_ambiente', [
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $transferred,
            'id_ambiente' => $this->aulaId,
        ]);
    }

    public function test_assistant_sees_their_room_the_unplanned_students_and_who_entered_through_it(): void
    {
        $exam = $this->sharedExam();
        $exam->classrooms()->attach($this->otraAulaId);
        $this->enrollStudents($this->grupoAjenoId, 1);
        [$planned, $unplanned] = $this->studentIds($this->grupoPropioId);
        [$outsideGroup] = $this->studentIds($this->grupoAjenoId);
        $this->planRoom($exam, $planned, $this->aulaId);
        $this->planRoom($exam, $outsideGroup, $this->aulaId);
        $this->registerEntry($exam, $outsideGroup, $this->grupoAjenoId, $this->otraAulaId);
        $assistant = $this->assistantInRoom($exam, $this->docenteId, $this->otraAulaId);

        $ids = $this->query->roster($assistant, $exam->id_examen)->pluck('id_estudiante')->all();

        $this->assertEqualsCanonicalizing([$unplanned, $outsideGroup], $ids);

        // Sin plan vigente nadie tiene ambiente planificado: la distribución es opcional.
        $exam->forceFill(['distribucion_suspendida_en' => now()])->save();
        $ids = $this->query->roster($assistant, $exam->id_examen)->pluck('id_estudiante')->all();
        $this->assertEqualsCanonicalizing([$planned, $unplanned, $outsideGroup], $ids);
        $this->assertDatabaseCount('distribucion_ambiente', 2);
    }

    public function test_a_finished_exam_reads_the_frozen_roster_and_marks_the_absent(): void
    {
        $exam = $this->sharedExam();
        [$entered, $absent] = $this->studentIds($this->grupoPropioId);
        $this->registerEntry($exam, $entered, $this->grupoPropioId, $this->aulaId, StudentExam::INGRESO);
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $absent,
            'id_grupo' => $this->grupoPropioId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::NO_INGRESO,
        ]);
        $exam->forceFill(['estado' => Exam::FINALIZADO])->save();
        // Quien se inscribe después de finalizar no entra en la nómina del examen.
        $this->enrollStudents($this->grupoPropioId, 1);

        $teacher = User::findOrFail($this->docenteId);
        $rows = $this->query->roster($teacher, $exam->id_examen)->get()->keyBy('id_estudiante');

        $this->assertCount(2, $rows);
        $this->assertSame('A_TIEMPO', $rows[$entered]->estado_ingreso);
        $this->assertSame('AUSENTE', $rows[$absent]->estado_ingreso);
        $statistics = $this->query->statistics($teacher, $exam->id_examen);
        $this->assertSame([0, 1], [$statistics['pendientes'], $statistics['ausentes']]);
    }

    public function test_roster_loads_all_rows_in_one_query_without_selecting_ci(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoPropioId, 8);
        $teacher = User::findOrFail($this->docenteId);

        DB::enableQueryLog();
        try {
            $rows = $this->query->roster($teacher, $exam->id_examen)->get();
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(10, $rows);
        $rosterQueries = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, '"estudiante"')));
        $this->assertCount(1, $rosterQueries);
        $this->assertDoesNotMatchRegularExpression('/"ci(?:_hmac|_cifrado)?"|"e"\.\*/i', $rosterQueries[0]);
    }

    public function test_special_case_remains_eligible_and_only_disabled_without_entry_is_not_applicable(): void
    {
        $exam = $this->sharedExam();
        $exam->forceFill($this->entryOpen(true))->save();
        [$special, $disabled] = $this->studentIds($this->grupoPropioId);

        foreach ([$special => StudentExam::CASO_ESPECIAL, $disabled => 'NO_HABILITADO'] as $studentId => $status) {
            DB::table('examen_estudiante')->insert([
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => $status,
                'estado_ingreso' => StudentExam::NO_INGRESO,
            ]);
        }

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)
            ->get()->keyBy('id_estudiante');

        $this->assertSame('CASO_ESPECIAL', $rows[$special]->estado_habilitacion);
        $this->assertTrue($rows[$special]->habilitado);
        $this->assertSame('PENDIENTE', $rows[$special]->estado_ingreso);
        $this->assertSame('NO_HABILITADO', $rows[$disabled]->estado_habilitacion);
        $this->assertFalse($rows[$disabled]->habilitado);
        $this->assertSame('NO_APLICA', $rows[$disabled]->estado_ingreso);
        $this->assertNull($rows[$special]->hora_ingreso);
        $this->assertNull($rows[$disabled]->hora_ingreso);
    }

    public function test_registered_entries_preserve_their_official_state_regardless_of_time_or_expulsion(): void
    {
        $exam = $this->sharedExam();
        [$ordinary, $late] = $this->studentIds($this->grupoPropioId);
        $entries = [
            $ordinary => [
                'estado_ingreso' => StudentExam::INGRESO,
                'hora_ingreso' => '08:40:00',
                'expulsado_en' => null,
            ],
            $late => [
                'estado_ingreso' => StudentExam::CON_RETRASO,
                'hora_ingreso' => '07:45:00',
                'expulsado_en' => now(),
            ],
        ];
        foreach ($entries as $studentId => $entry) {
            DB::table('examen_estudiante')->insert($entry + [
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => 'NO_HABILITADO',
                'id_ambiente' => $this->aulaId,
            ]);
        }

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)
            ->get()->keyBy('id_estudiante');

        $this->assertSame('A_TIEMPO', $rows[$ordinary]->estado_ingreso);
        $this->assertSame('08:40:00', $rows[$ordinary]->hora_ingreso);
        $this->assertNull($rows[$ordinary]->expulsado_en);
        $this->assertSame('CON_RETRASO', $rows[$late]->estado_ingreso);
        $this->assertSame('07:45:00', $rows[$late]->hora_ingreso);
        $this->assertNotNull($rows[$late]->expulsado_en);
        foreach ($rows as $row) {
            $this->assertSame('NO_HABILITADO', $row->estado_habilitacion);
            $this->assertFalse($row->habilitado);
        }
    }

    public function test_registered_entries_with_missing_hours_keep_their_official_classification(): void
    {
        $exam = $this->sharedExam();
        [$ordinary, $late] = $this->studentIds($this->grupoPropioId);

        // Simula datos históricos incompletos. PostgreSQL revierte el DDL al cerrar la transacción de prueba.
        DB::statement('ALTER TABLE examen_estudiante DROP CONSTRAINT chk_examen_estudiante_hora_ingreso');
        foreach ([$ordinary => StudentExam::INGRESO, $late => StudentExam::CON_RETRASO] as $studentId => $status) {
            DB::table('examen_estudiante')->insert([
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => 'NO_HABILITADO',
                'estado_ingreso' => $status,
                'hora_ingreso' => null,
                'id_ambiente' => $this->aulaId,
            ]);
        }

        $rows = $this->query->roster(User::findOrFail($this->docenteId), $exam->id_examen)
            ->get()->keyBy('id_estudiante');

        $this->assertSame('A_TIEMPO', $rows[$ordinary]->estado_ingreso);
        $this->assertSame('CON_RETRASO', $rows[$late]->estado_ingreso);
        foreach ($rows as $row) {
            $this->assertNull($row->hora_ingreso);
            $this->assertSame('real', $row->origen_ambiente);
        }
    }

    public function test_roster_refuses_access_without_membership_in_the_exam(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO]);
        $exam->groups()->attach($this->grupoPropioId);

        $this->expectException(AuthorizationException::class);
        $this->query->roster(User::findOrFail($this->otroDocenteId), $exam->id_examen)->get();
    }

    public function test_statistics_use_the_full_roster_and_keep_eligibility_separate_from_entry(): void
    {
        $exam = $this->sharedExam();
        $this->enrollStudents($this->grupoPropioId, 4);
        [, $special, $disabled, $withoutTime, $expelledLate, $ordinary] = $this->studentIds($this->grupoPropioId);
        $teacher = User::findOrFail($this->docenteId);

        // El CHECK se restaura al revertir la transacción del caso con datos históricos incompletos.
        DB::statement('ALTER TABLE examen_estudiante DROP CONSTRAINT chk_examen_estudiante_hora_ingreso');
        $entries = [
            [$special, StudentExam::CASO_ESPECIAL, StudentExam::NO_INGRESO, null, null],
            [$disabled, 'NO_HABILITADO', StudentExam::NO_INGRESO, null, null],
            [$withoutTime, 'NO_HABILITADO', StudentExam::INGRESO, null, null],
            [$expelledLate, StudentExam::CASO_ESPECIAL, StudentExam::CON_RETRASO, '08:30', now()],
            [$ordinary, StudentExam::HABILITADO, StudentExam::INGRESO, '08:05', null],
        ];
        foreach ($entries as [$studentId, $eligibility, $entry, $entryTime, $expulsion]) {
            DB::table('examen_estudiante')->insert([
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_grupo' => $this->grupoPropioId,
                'estado_habilitacion' => $eligibility,
                'estado_ingreso' => $entry,
                'hora_ingreso' => $entryTime,
                'expulsado_en' => $expulsion,
            ]);
        }

        $partialRoster = $this->query->roster($teacher, $exam->id_examen)
            ->where('nomina.estado_ingreso', 'A_TIEMPO')->limit(1)->get();
        $this->assertCount(1, $partialRoster);

        DB::enableQueryLog();
        try {
            $statistics = $this->query->statistics($teacher, $exam->id_examen);
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame([
            'total' => 6,
            'habilitados' => 4,
            'no_habilitados' => 2,
            'a_tiempo' => 2,
            'con_retraso' => 1,
            'pendientes' => 2,
            'ausentes' => 0,
            'expulsados' => 1,
        ], $statistics);
        $aggregateQueries = array_filter($queries, fn (string $sql) => str_contains($sql, 'COUNT(*) FILTER'));
        $this->assertCount(1, $aggregateQueries);
    }

    public function test_statistics_cover_the_whole_exam_for_teachers_and_the_room_for_assistants(): void
    {
        $exam = $this->sharedExam();
        $exam->classrooms()->attach($this->otraAulaId);
        $this->enrollStudents($this->grupoPropioId, 1);
        $this->enrollStudents($this->grupoAjenoId, 1);
        [$inRoom, $otherRoom] = $this->studentIds($this->grupoPropioId);
        [$outsideGroup] = $this->studentIds($this->grupoAjenoId);
        $this->registerEntry($exam, $inRoom, $this->grupoPropioId, $this->aulaId);
        $this->registerEntry($exam, $otherRoom, $this->grupoPropioId, $this->otraAulaId);
        $this->registerEntry($exam, $outsideGroup, $this->grupoAjenoId, $this->aulaId, StudentExam::INGRESO);
        $assistant = $this->assistantInRoom($exam, $this->docenteId, $this->aulaId);
        $whole = [
            'total' => 4, 'habilitados' => 4, 'no_habilitados' => 0,
            'a_tiempo' => 1, 'con_retraso' => 2, 'pendientes' => 1, 'ausentes' => 0, 'expulsados' => 0,
        ];

        $this->assertSame($whole, $this->query->statistics(User::findOrFail($this->docenteId), $exam->id_examen));
        $this->assertSame($whole, $this->query->statistics(User::findOrFail($this->otroDocenteId), $exam->id_examen));
        $this->assertSame([
            'total' => 3, 'habilitados' => 3, 'no_habilitados' => 0,
            'a_tiempo' => 1, 'con_retraso' => 1, 'pendientes' => 1, 'ausentes' => 0, 'expulsados' => 0,
        ], $this->query->statistics($assistant, $exam->id_examen));
    }

    public function test_statistics_return_zero_counts_for_an_empty_roster(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        $exam->groups()->attach($this->grupoAjenoId);

        $this->assertSame([
            'total' => 0, 'habilitados' => 0, 'no_habilitados' => 0,
            'a_tiempo' => 0, 'con_retraso' => 0, 'pendientes' => 0, 'ausentes' => 0, 'expulsados' => 0,
        ], $this->query->statistics(User::findOrFail($this->docenteId), $exam->id_examen));
    }

    private function sharedExam(): Exam
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);
        $exam->groups()->attach([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);

        return $exam;
    }

    private function assistantInRoom(Exam $exam, string $teacherId, int $roomId): User
    {
        $this->assignAuxiliarRole($this->mariaId);
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->mariaId,
            'id_usuario_docente_habilita' => $teacherId,
            'id_ambiente' => $roomId,
            'tipo' => ExamAssistant::TYPE_GROUP,
        ]);

        return User::findOrFail($this->mariaId);
    }

    private function planRoom(Exam $exam, int $studentId, int $roomId): void
    {
        DB::table('distribucion_ambiente')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_ambiente' => $roomId,
            'id_usuario_asignador' => $this->docenteId,
            'asignado_en' => now(),
        ]);
    }

    private function registerEntry(
        Exam $exam,
        int $studentId,
        int $groupId,
        int $roomId,
        string $entry = StudentExam::CON_RETRASO
    ): void {
        StudentExam::create([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_grupo' => $groupId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => $entry,
            'hora_ingreso' => '08:15',
            'id_ambiente' => $roomId,
        ]);
    }

    private function registerExceptionalInRoom(Exam $exam, int $roomId): int
    {
        $studentId = DB::table('estudiante')->insertGetId([
            'cod_sis' => '202600778',
            'nombre' => 'Luis',
            'apellido_paterno' => 'López',
            'estado' => RecordStatus::ACTIVE,
        ], 'id_estudiante');
        $this->offerCareerInGroup($this->grupoPropioId, $this->sistemasId);
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'es_excepcional' => true,
            'motivo_excepcional' => 'Registro aprobado para el examen.',
            'id_usuario_docente_excepcional' => $this->docenteId,
            'id_grupo_excepcional' => $this->grupoPropioId,
            'id_carrera_excepcional' => $this->sistemasId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::NO_INGRESO,
            'id_ambiente' => $roomId,
        ]);

        return $studentId;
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
