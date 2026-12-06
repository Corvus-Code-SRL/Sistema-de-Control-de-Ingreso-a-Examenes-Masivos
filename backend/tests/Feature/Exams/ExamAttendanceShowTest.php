<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\Role;
use App\Models\StudentExam;
use App\Services\EntryControl\RoomAssignmentService;
use App\Support\RecordStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsCollaboratorInvitations;
use Tests\Concerns\SeedsExamAssistants;
use Tests\TestCase;

/** Comprueba el detalle paginado y el alcance de sus filas y metadatos. */
class ExamAttendanceShowTest extends TestCase
{
    use AssignsIncidentRole;
    use DatabaseTransactions;
    use SeedsCollaboratorInvitations;
    use SeedsExamAssistants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedExamAssistants();
    }

    public function test_detail_paginates_120_students_with_live_distribution_and_constant_query_count(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        $firstIds = $this->studentIds($this->grupoPropioId);
        $this->planRooms($exam, $firstIds);
        [$small, $smallQueries] = $this->trackedDetail($exam);
        $small->assertOk()->assertJsonCount(2, 'data.estudiantes');

        $this->enrollStudents($this->grupoPropioId, 118);
        $ids = $this->studentIds($this->grupoPropioId);
        DB::table('estudiante')->whereIn('id_estudiante', $ids)->update([
            'nombre' => 'Ana', 'apellido_paterno' => 'Pérez', 'apellido_materno' => null,
        ]);
        $this->planRooms($exam, array_slice($ids, 2));

        $returned = [];
        foreach ([1 => 50, 2 => 50, 3 => 20] as $page => $size) {
            [$response, $queries] = $this->trackedDetail($exam, ['page' => $page]);
            $response->assertOk()->assertJsonCount($size, 'data.estudiantes')
                ->assertJsonPath('meta.current_page', $page)
                ->assertJsonPath('meta.last_page', 3)
                ->assertJsonPath('meta.per_page', 50)
                ->assertJsonPath('meta.total', 120)
                ->assertJsonPath('meta.estadisticas.total', 120)
                ->assertJsonPath('data.estudiantes.0.origen_ambiente', 'planificado');
            $this->assertSame($smallQueries, $queries);
            $returned = array_merge($returned, array_column($response->json('data.estudiantes'), 'id_estudiante'));
        }

        $this->assertSame($ids, $returned);
        $this->getJson($this->url($exam, ['page' => 999]))->assertOk()
            ->assertJsonPath('meta.current_page', 3)->assertJsonCount(20, 'data.estudiantes');
    }

    public function test_catalog_and_detail_hide_ci_and_search_matches_only_names_and_sis(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$first, $second] = $this->studentIds($this->grupoPropioId);
        $ci = '90773345';
        $ciHash = $this->ciHash($ci);
        DB::table('estudiante')->where('id_estudiante', $first)->update([
            'nombre' => 'José', 'apellido_paterno' => 'Muñoz', 'apellido_materno' => 'Ávila',
            'cod_sis' => '202677111', 'ci_hmac' => $ciHash,
        ]);
        DB::table('estudiante')->where('id_estudiante', $second)->update(['nombre' => 'Literal % _ \\']);

        $responses = [
            $this->getJson('/api/examenes/seguimiento-ingreso')->assertOk()
                ->assertJsonPath('data.0.id_examen', $exam->id_examen),
            $this->getJson($this->url($exam))->assertOk()->assertJsonCount(2, 'data.estudiantes'),
        ];

        foreach (['AVILA jose munoz', '202677111'] as $term) {
            $responses[] = $this->getJson($this->url($exam, ['q' => $term]))->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.estudiantes.0.nombre_completo', 'Muñoz Ávila José')
                ->assertJsonPath('data.estudiantes.0.cod_sis', '202677111');
        }
        foreach ($responses as $response) {
            $response->assertDontSee($ci)->assertDontSee($ciHash);
            $this->assertDoesNotMatchRegularExpression('/"ci(?:_hmac|_cifrado)?"\s*:/i', $response->getContent());
        }

        foreach (['%', '_', '\\'] as $term) {
            $this->getJson($this->url($exam, ['q' => $term]))->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.estudiantes.0.id_estudiante', $second);
        }

        foreach ([$ci, $ciHash] as $identity) {
            $this->getJson($this->url($exam, ['q' => $identity]))->assertOk()
                ->assertJsonPath('meta.total', 0)->assertJsonPath('meta.estadisticas.total', 2);
        }
    }

    public function test_order_is_by_both_surnames_then_name_and_then_student_id(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        $this->enrollStudents($this->grupoPropioId, 3);
        $ids = $this->studentIds($this->grupoPropioId);
        $names = [
            ['Mora', 'Burgos', 'Ana'],
            ['Alba', 'Zapata', 'Eva'],
            ['Mora', 'Arias', 'Luis'],
            ['Mora', 'Arias', 'Ana'],
            ['Mora', 'Arias', 'Ana'],
        ];
        foreach ($names as $index => [$paternal, $maternal, $name]) {
            DB::table('estudiante')->where('id_estudiante', $ids[$index])->update([
                'apellido_paterno' => $paternal, 'apellido_materno' => $maternal, 'nombre' => $name,
            ]);
        }

        $response = $this->getJson($this->url($exam))->assertOk();
        $this->assertSame([$ids[1], $ids[3], $ids[4], $ids[2], $ids[0]], array_column(
            $response->json('data.estudiantes'),
            'id_estudiante'
        ));
    }

    public function test_filters_combine_and_the_teacher_can_find_unassigned_students(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$registered, $pending] = $this->studentIds($this->grupoPropioId);
        $this->recordEntry($exam, $registered, $this->grupoPropioId, $this->aulaId, StudentExam::CASO_ESPECIAL);
        $sis = DB::table('estudiante')->where('id_estudiante', $registered)->value('cod_sis');

        $this->getJson($this->url($exam, [
            'q' => $sis,
            'carrera' => $this->sistemasId,
            'ambiente' => $this->aulaId,
            'habilitacion' => 'CASO_ESPECIAL',
            'estado_ingreso' => 'A_TIEMPO',
            'tipo_estudiante' => 'regular',
        ]))->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $registered)
            ->assertJsonPath('data.estudiantes.0.es_excepcional', false)
            ->assertJsonPath('data.estudiantes.0.hora_ingreso', '08:15')
            ->assertJsonPath('meta.estadisticas', [
                'total' => 2, 'habilitados' => 2, 'no_habilitados' => 0,
                'a_tiempo' => 1, 'con_retraso' => 0, 'pendientes' => 1, 'ausentes' => 0, 'expulsados' => 0,
            ]);

        $this->getJson($this->url($exam, ['ambiente' => 'sin_asignar', 'estado_ingreso' => 'PENDIENTE']))
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $pending)
            ->assertJsonPath('data.estudiantes.0.id_ambiente', null)
            ->assertJsonPath('meta.filtros.ambientes.1', [
                'id_ambiente' => null, 'nro_aula' => 'Sin ambiente asignado',
            ]);

        $this->getJson($this->url($exam, ['ambiente' => $this->aulaId, 'estado_ingreso' => 'PENDIENTE']))
            ->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.estadisticas.pendientes', 1);
    }

    public function test_student_type_filters_before_pagination_and_keeps_the_roster_statistics(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        $this->enrollStudents($this->grupoPropioId, 49);
        DB::table('estudiante')->whereIn('id_estudiante', $this->studentIds($this->grupoPropioId))
            ->update(['apellido_paterno' => 'Alba']);
        $exceptional = $this->recordExceptionalStudent($exam, '202677001', $this->grupoPropioId, $this->aulaId);

        $all = $this->getJson($this->url($exam, ['page' => 2]))->assertOk()
            ->assertJsonPath('meta.total', 52)->assertJsonCount(2, 'data.estudiantes')
            ->assertJsonPath('data.estudiantes.1.id_estudiante', $exceptional);

        $this->getJson($this->url($exam, ['tipo_estudiante' => 'excepcional']))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.last_page', 1)
            ->assertJsonCount(1, 'data.estudiantes')
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $exceptional)
            ->assertJsonPath('data.estudiantes.0.es_excepcional', true)
            ->assertJsonPath('data.estudiantes.0.estado_habilitacion', 'HABILITADO')
            ->assertJsonPath('meta.estadisticas', $all->json('meta.estadisticas'));

        $this->getJson($this->url($exam, ['tipo_estudiante' => 'regular', 'page' => 2]))->assertOk()
            ->assertJsonPath('meta.total', 51)->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(1, 'data.estudiantes')->assertJsonPath('data.estudiantes.0.es_excepcional', false)
            ->assertJsonPath('meta.estadisticas', $all->json('meta.estadisticas'));
    }

    public function test_exceptional_filter_covers_all_groups_for_teachers_and_the_room_for_assistants(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $inScope = $this->recordExceptionalStudent($exam, '202677001', $this->grupoPropioId, $this->aulaId);
        $otherRoom = $this->recordExceptionalStudent($exam, '202677002', $this->grupoPropioId, $this->otraAulaId);
        $otherGroup = $this->recordExceptionalStudent($exam, '202677003', $this->grupoAjenoId, $this->aulaId);
        [$regular] = $this->studentIds($this->grupoPropioId);
        $this->recordEntry($exam, $regular, $this->grupoPropioId, $this->aulaId);
        $url = $this->url($exam, ['tipo_estudiante' => 'excepcional']);

        $teacher = $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.estadisticas.total', 5);
        $this->assertSame(
            [$inScope, $otherRoom, $otherGroup],
            array_column($teacher->json('data.estudiantes'), 'id_estudiante')
        );

        $this->actAsAssistant($exam);
        // Su ambiente (3) y el estudiante regular sin ambiente planificado.
        $assistant = $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.estadisticas.total', 4);
        $this->assertSame([$inScope, $otherGroup], array_column($assistant->json('data.estudiantes'), 'id_estudiante'));
    }

    public function test_rows_statistics_and_filters_obey_the_assistants_room(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $this->enrollStudents($this->grupoAjenoId, 1);
        [$inScope, $otherRoom] = $this->studentIds($this->grupoPropioId);
        [$otherTeacher] = $this->studentIds($this->grupoAjenoId);
        DB::table('grupo_estudiante')->where('id_estudiante', $otherTeacher)
            ->update(['id_carrera' => $this->informaticaId]);
        $this->recordEntry($exam, $inScope, $this->grupoPropioId, $this->aulaId);
        $this->recordEntry($exam, $otherRoom, $this->grupoPropioId, $this->otraAulaId);
        $this->recordEntry($exam, $otherTeacher, $this->grupoAjenoId, $this->aulaId, 'NO_HABILITADO');
        $this->actAsAssistant($exam);

        $response = $this->getJson($this->url($exam))->assertOk()->assertJsonCount(2, 'data.estudiantes')
            ->assertJsonCount(2, 'data.grupos')->assertJsonPath('data.id_ambiente_asignado', $this->aulaId)
            ->assertJsonPath('meta.estadisticas.total', 2)->assertJsonPath('meta.estadisticas.no_habilitados', 1)
            ->assertJsonCount(2, 'meta.filtros.carreras')
            ->assertJsonPath('meta.filtros.ambientes', [['id_ambiente' => $this->aulaId, 'nro_aula' => '691A']])
            ->assertJsonPath('meta.filtros.estados_ingreso', ['A_TIEMPO']);
        $this->assertEqualsCanonicalizing(
            [$inScope, $otherTeacher],
            array_column($response->json('data.estudiantes'), 'id_estudiante')
        );

        $this->getJson($this->url($exam, ['carrera' => $this->informaticaId, 'ambiente' => $this->otraAulaId]))
            ->assertOk()->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.filtros', $response->json('meta.filtros'))
            ->assertJsonPath('meta.estadisticas', $response->json('meta.estadisticas'));
    }

    public function test_expelled_and_not_eligible_filters_have_their_totals(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$expelled, $disabled] = $this->studentIds($this->grupoPropioId);
        $this->recordEntry($exam, $expelled, $this->grupoPropioId, $this->aulaId);
        $this->recordEntry($exam, $disabled, $this->grupoPropioId, $this->aulaId, 'NO_HABILITADO');
        DB::table('examen_estudiante')->where('id_examen', $exam->id_examen)->where('id_estudiante', $expelled)
            ->update(['expulsado_en' => now()]);

        $this->getJson($this->url($exam, ['expulsados' => '1']))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.estudiantes.0.id_estudiante', $expelled)
            ->assertJsonPath('meta.estadisticas.expulsados', 1)
            ->assertJsonPath('meta.estadisticas.no_habilitados', 1);
        $this->getJson($this->url($exam, ['habilitacion' => 'NO_HABILITADO']))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.estudiantes.0.id_estudiante', $disabled);
    }

    public function test_a_list_by_group_orders_by_group_and_names_each_teacher_without_extra_queries(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId, $this->grupoAjenoId]);
        $this->createInvitation($exam, $this->otroDocenteId, ExamInvitation::ACEPTADA);
        $this->enrollStudents($this->grupoAjenoId, 1);
        DB::table('grupo')->where('id_grupo', $this->grupoPropioId)->update(['num_grupo' => '10']);
        DB::table('grupo')->where('id_grupo', $this->grupoAjenoId)->update(['num_grupo' => '4']);
        [$last] = $this->studentIds($this->grupoAjenoId);
        DB::table('estudiante')->where('id_estudiante', $last)->update(['apellido_paterno' => 'Zurita']);

        [$flat, $flatQueries] = $this->trackedDetail($exam);
        $flat->assertOk()->assertJsonPath('data.lista_por_grupo', false)
            ->assertJsonPath('data.estudiantes.2.id_estudiante', $last);

        DB::table('invitacion_examen')->where('id_examen', $exam->id_examen)->update(['lista_por_grupo' => true]);

        [$grouped, $groupedQueries] = $this->trackedDetail($exam);
        $grouped->assertOk()->assertJsonPath('data.lista_por_grupo', true)
            ->assertJsonPath('data.grupos.0.id_grupo', $this->grupoAjenoId)
            ->assertJsonPath('data.grupos.1.id_grupo', $this->grupoPropioId)
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $last);
        $this->assertNotEmpty($grouped->json('data.grupos.0.docente'));
        $this->assertSame($flatQueries, $groupedQueries);
    }

    public function test_a_finished_exam_is_readable_and_shows_the_absent(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$entered, $absent] = $this->studentIds($this->grupoPropioId);
        $this->recordEntry($exam, $entered, $this->grupoPropioId, $this->aulaId);
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $absent,
            'id_grupo' => $this->grupoPropioId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::NO_INGRESO,
        ]);
        $exam->forceFill(['estado' => Exam::FINALIZADO])->save();

        $this->getJson($this->url($exam, ['estado_ingreso' => 'AUSENTE']))->assertOk()
            ->assertJsonPath('data.estado', Exam::FINALIZADO)
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.estudiantes.0.id_estudiante', $absent)
            ->assertJsonPath('meta.estadisticas.ausentes', 1)->assertJsonPath('meta.estadisticas.pendientes', 0);
    }

    public function test_summary_returns_only_totals_within_the_scope(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$inRoom, $otherRoom] = $this->studentIds($this->grupoPropioId);
        $this->recordEntry($exam, $inRoom, $this->grupoPropioId, $this->aulaId);
        $this->recordEntry($exam, $otherRoom, $this->grupoPropioId, $this->otraAulaId);
        $url = "/api/examenes/{$exam->id_examen}/seguimiento-ingreso/resumen";

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.estadisticas.a_tiempo', 2)
            ->assertJsonPath('data.ambiente_asignado', null)
            ->assertJsonPath('data.incidencias_pendientes', 0)
            ->assertJsonMissingPath('data.estudiantes');

        $this->actAsAssistant($exam);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.estadisticas.a_tiempo', 1)
            ->assertJsonPath('data.ambiente_asignado', '691A');

        $this->actAsTeacher($this->otroDocenteId);
        $this->getJson($url)->assertForbidden();
    }

    public function test_confirmed_entry_in_another_room_changes_the_assistants_rosters(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], ['estado' => Exam::PROGRAMADO]);
        [$studentId] = $this->studentIds($this->grupoPropioId);
        $this->removeOtherStudents($studentId);
        $this->planRooms($exam, [$studentId]);
        $this->actAsAssistant($exam);
        $this->assignAuxiliarRole($this->jorgeId);
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->jorgeId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $this->otraAulaId,
            'tipo' => ExamAssistant::TYPE_GROUP,
        ]);
        app(RoomAssignmentService::class)->prepare($exam->id_examen);

        $this->getJson($this->url($exam))->assertOk()->assertJsonCount(1, 'data.estudiantes')
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $studentId)
            ->assertJsonPath('data.estudiantes.0.id_ambiente', $this->aulaId)
            ->assertJsonPath('data.estudiantes.0.origen_ambiente', 'planificado');

        $this->actAsUserId($this->jorgeId);
        $this->getJson($this->url($exam))->assertOk()->assertJsonCount(0, 'data.estudiantes');

        $this->postJson("/api/control-ingreso/examenes/{$exam->id_examen}/confirmar-ingreso", [
            'id_estudiante' => $studentId,
            'id_ambiente' => $this->otraAulaId,
            'confirmar_aviso_ambiente' => true,
        ])->assertCreated()
            ->assertJsonPath('data.id_ambiente', $this->otraAulaId)
            ->assertJsonPath('data.id_ambiente_planificado', $this->aulaId);

        $this->getJson($this->url($exam))->assertOk()->assertJsonCount(1, 'data.estudiantes')
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $studentId)
            ->assertJsonPath('data.estudiantes.0.id_ambiente', $this->otraAulaId)
            ->assertJsonPath('data.estudiantes.0.origen_ambiente', 'real')
            ->assertJsonPath('meta.estadisticas.a_tiempo', 1);

        $this->actAsUserId($this->mariaId);
        $this->getJson($this->url($exam))->assertOk()->assertJsonCount(0, 'data.estudiantes')
            ->assertJsonPath('meta.estadisticas.total', 0);
        $this->assertDatabaseHas('distribucion_ambiente', [
            'id_examen' => $exam->id_examen, 'id_estudiante' => $studentId, 'id_ambiente' => $this->aulaId,
        ]);
    }

    public function test_detail_rechecks_assignment_revocation_between_requests(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        [$studentId] = $this->studentIds($this->grupoPropioId);
        $this->removeOtherStudents($studentId);
        $this->planRooms($exam, [$studentId]);
        $this->actAsAssistant($exam);

        $this->getJson($this->url($exam))->assertOk()->assertJsonCount(1, 'data.estudiantes')
            ->assertJsonPath('data.estudiantes.0.id_estudiante', $studentId);
        ExamAssistant::forExamAndAssistant($exam->id_examen, $this->mariaId)->delete();

        $response = $this->getJson($this->url($exam))->assertForbidden();
        $this->assertArrayNotHasKey('data', $response->json());
        $this->assertArrayNotHasKey('meta', $response->json());
    }

    public function test_detail_uses_official_state_instead_of_timer_and_denies_ineligible_exams(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId], ['estado' => Exam::PROGRAMADO]);
        $this->getJson($this->url($exam))->assertStatus(409);

        $exam->forceFill($this->entryOpen())->save();
        $this->getJson($this->url($exam))->assertOk()->assertJsonPath('data.estado', Exam::PROGRAMADO);

        $exam->forceFill([
            'estado' => Exam::EN_CURSO,
            'cronometro_iniciado_en' => now()->subMinutes(30),
            'cronometro_vence_en' => now()->subMinutes(5),
        ])->save();
        $this->getJson($this->url($exam))->assertOk()->assertJsonPath('data.estado', Exam::EN_CURSO);

        $exam->forceFill(['estado' => Exam::FINALIZADO])->save();
        $this->getJson($this->url($exam))->assertOk()->assertJsonPath('data.estado', Exam::FINALIZADO);

        $cancelled = $this->examForGroups([$this->grupoPropioId], ['estado' => Exam::PROGRAMADO]);
        $cancelled->forceFill(['estado' => Exam::CANCELADO])->save();
        $response = $this->getJson($this->url($cancelled))->assertStatus(409);
        $this->assertArrayNotHasKey('data', $response->json());

        $this->actAsTeacher($this->otroDocenteId);
        $this->getJson($this->url($exam))->assertForbidden();
    }

    public function test_invited_teacher_consults_its_own_exam_and_gets_403_in_another(): void
    {
        $guestId = $this->createTeacherAccount('Marta', 'Núñez', '202611012', $this->calculoId, [
            'rol' => Role::INVITADO,
        ]);
        $guestGroupId = (int) DB::table('grupo')->where('id_usuario_docente', $guestId)->value('id_grupo');
        $own = $this->examForGroups([$guestGroupId], ['id_usuario_docente' => $guestId]);
        $foreign = $this->examForGroups([$this->grupoPropioId]);
        $this->actAsUserId($guestId);

        $this->getJson($this->url($own))->assertOk()
            ->assertJsonPath('data.grupos.0.id_grupo', $guestGroupId)
            ->assertJsonCount(1, 'data.grupos');
        $this->getJson($this->url($foreign))->assertForbidden();
    }

    public function test_detail_validates_filters_and_requires_authentication(): void
    {
        $exam = $this->examForGroups([$this->grupoPropioId]);
        $this->getJson($this->url($exam, [
            'q' => str_repeat('x', 101), 'page' => 0, 'carrera' => 'otra', 'ambiente' => 'ninguno',
            'habilitacion' => 'INEXISTENTE', 'estado_ingreso' => 'INEXISTENTE', 'tipo_estudiante' => 'CASO_ESPECIAL',
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'q', 'page', 'carrera', 'ambiente', 'habilitacion', 'estado_ingreso', 'tipo_estudiante',
        ]);

        $this->actAsGuest();
        $this->getJson($this->url($exam))->assertUnauthorized();
    }

    public function test_detail_uses_the_polling_quota_without_contending_with_the_catalog(): void
    {
        config(['sciem.rate_limits.polling' => 2]);
        $exam = $this->examForGroups([$this->grupoPropioId]);

        $this->getJson($this->url($exam))->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $this->getJson($this->url($exam))->assertOk();
        $this->getJson($this->url($exam))->assertStatus(429)->assertHeader('Retry-After');
        $this->getJson('/api/examenes/seguimiento-ingreso')->assertOk()->assertJsonCount(1, 'data');
    }

    private function examForGroups(array $groups, array $overrides = []): Exam
    {
        $exam = $this->createExam(
            array_merge(['estado' => Exam::EN_CURSO], $overrides),
            [$this->aulaId, $this->otraAulaId]
        );
        $exam->groups()->attach($groups);

        return $exam;
    }

    private function studentIds(int $groupId): array
    {
        return DB::table('grupo_estudiante')->where('id_grupo', $groupId)
            ->orderBy('id_estudiante')->pluck('id_estudiante')->all();
    }

    /** Sin ambiente planificado un estudiante lo ven todos los auxiliares; aquí solo interesa uno. */
    private function removeOtherStudents(int $studentId): void
    {
        DB::table('grupo_estudiante')->where('id_grupo', $this->grupoPropioId)
            ->where('id_estudiante', '<>', $studentId)->delete();
    }

    private function planRooms(Exam $exam, array $ids): void
    {
        $assignments = [];
        foreach ($ids as $index => $studentId) {
            $assignments[] = [
                'id_examen' => $exam->id_examen,
                'id_estudiante' => $studentId,
                'id_ambiente' => $index % 2 === 0 ? $this->aulaId : $this->otraAulaId,
                'id_usuario_asignador' => $this->docenteId,
                'asignado_en' => now(),
            ];
        }
        DB::table('distribucion_ambiente')->insert($assignments);
    }

    private function recordEntry(
        Exam $exam,
        int $studentId,
        int $groupId,
        int $roomId,
        string $eligibility = StudentExam::HABILITADO
    ): void {
        StudentExam::create([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'id_grupo' => $groupId,
            'id_ambiente' => $roomId,
            'estado_habilitacion' => $eligibility,
            'estado_ingreso' => StudentExam::INGRESO,
            'hora_ingreso' => '08:15',
        ]);
    }

    private function recordExceptionalStudent(Exam $exam, string $sis, int $groupId, int $roomId): int
    {
        $studentId = DB::table('estudiante')->insertGetId([
            'cod_sis' => $sis,
            'nombre' => 'Andrea',
            'apellido_paterno' => 'Zapata',
            'estado' => RecordStatus::ACTIVE,
        ], 'id_estudiante');
        DB::table('grupo_oferta')->insertOrIgnore([
            'id_grupo' => $groupId,
            'id_carrera' => $this->sistemasId,
            'id_materia' => $this->calculoId,
            'id_gestion_periodo' => $this->periodoActivoId,
        ]);
        DB::table('examen_estudiante')->insert([
            'id_examen' => $exam->id_examen,
            'id_estudiante' => $studentId,
            'es_excepcional' => true,
            'motivo_excepcional' => 'Registro aprobado para el examen.',
            'id_usuario_docente_excepcional' => $this->docenteId,
            'id_grupo_excepcional' => $groupId,
            'id_carrera_excepcional' => $this->sistemasId,
            'estado_habilitacion' => StudentExam::HABILITADO,
            'estado_ingreso' => StudentExam::NO_INGRESO,
            'id_ambiente' => $roomId,
        ]);

        return $studentId;
    }

    private function actAsAssistant(Exam $exam): void
    {
        $this->assignAuxiliarRole($this->mariaId);
        ExamAssistant::create([
            'id_examen' => $exam->id_examen,
            'id_usuario' => $this->mariaId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $this->aulaId,
            'tipo' => ExamAssistant::TYPE_GROUP,
        ]);
        $this->actAsUserId($this->mariaId);
    }

    private function url(Exam $exam, array $filters = []): string
    {
        $url = "/api/examenes/{$exam->id_examen}/seguimiento-ingreso";

        return $filters === [] ? $url : $url . '?' . http_build_query($filters);
    }

    /** @return array{TestResponse, int} */
    private function trackedDetail(Exam $exam, array $filters = []): array
    {
        DB::enableQueryLog();
        try {
            $response = $this->getJson($this->url($exam, $filters));

            return [$response, count(DB::getQueryLog())];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
