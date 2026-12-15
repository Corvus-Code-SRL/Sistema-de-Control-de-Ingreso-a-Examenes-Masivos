<?php

namespace Tests\Feature\Security;

use App\Models\Exam;
use App\Models\Role;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\Security\UserRoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/**
 * El rol Invitado (docente sin código SIS) ejerce la docencia pero no la Central de Riesgo, los
 * auxiliares de grupo, ni las funciones aún sin construir (config sciem.access).
 */
class InvitedTeacherAccessTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;
    use AssignsIncidentRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();
        $this->makeGuest($this->docenteId);
        $this->actAsTeacher($this->docenteId);
    }

    private function makeGuest(string $userId): void
    {
        DB::table('usuario')->where('id_usuario', $userId)->update(['cod_sis' => 'INV4821']);
        DB::table('usuario_rol')->where('id_usuario', $userId)->whereNull('fecha_fin')
            ->update(['fecha_fin' => now()]);
        $this->assignRole($userId, Role::INVITADO);
    }

    public function test_el_mapa_de_acceso_define_las_funciones_con_la_decision_del_invitado(): void
    {
        $access = config('sciem.access');

        $this->assertSame([
            'teaching', 'exam_assistants', 'incidents', 'risk_center',
            'group_assistants', 'report_assistant', 'special_cases', 'invite_teachers', 'audit_log', 'risk_rectify',
            'risk_rectify_confirm', 'exam_timer', 'eligible_list', 'room_distribution', 'temporary_assistants',
            'exam_attendance', 'exam_extension', 'exam_schedule', 'assistant_schedule', 'assistant_groups',
        ], array_keys($access));

        $allowed = [
            'teaching' => true, 'exam_assistants' => true, 'incidents' => true, 'risk_center' => false,
            'group_assistants' => false, 'report_assistant' => false, 'special_cases' => false,
            'invite_teachers' => false, 'exam_timer' => true, 'eligible_list' => true,
            'room_distribution' => true, 'temporary_assistants' => true,
            'exam_attendance' => true,
        ];

        foreach ($allowed as $feature => $invitedCan) {
            $this->assertSame($invitedCan, in_array(Role::INVITADO, $access[$feature], true), $feature);
            $this->assertContains(Role::DOCENTE, $access[$feature], "El Docente conserva {$feature}");
        }

        // La bitácora es solo del Administrador: ni el Docente ni el Invitado la ejercen.
        $this->assertSame([Role::ADMINISTRADOR], $access['audit_log']);

        // Rectificar la Central de Riesgo (HU-062) tampoco: solo el Administrador.
        $this->assertSame([Role::ADMINISTRADOR], $access['risk_rectify']);

        // Responder las solicitudes de rectificación es del docente que aprobó el reporte: el Invitado también
        // aprueba reportes, así que la ejerce igual que el Docente.
        $this->assertSame([Role::DOCENTE, Role::INVITADO], $access['risk_rectify_confirm']);
    }

    public function test_invitado_registra_un_examen_propio(): void
    {
        $this->postJson('/api/examenes', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.id_usuario_docente', $this->docenteId);
    }

    public function test_invitado_creador_inicia_el_cronometro_de_su_examen(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17T14:10:00-04:00'));
        $exam = $this->createExam([
            'fecha' => '2026-11-17', 'hora_inicio' => '14:00', 'duracion' => 120, 'estado' => Exam::EN_CURSO,
        ]);

        $this->postJson("/api/examenes/{$exam->id_examen}/cronometro", ['minutos' => 60])
            ->assertOk()
            ->assertJsonPath('data.examen.cronometro_vence_en', '2026-11-17T19:10:00+00:00');
        $this->getJson('/api/examenes/cronometros')->assertOk()->assertJsonCount(1, 'data.examenes');
        $this->travelBack();
    }

    public function test_invitado_cierra_el_ingreso_ordinario_de_su_examen(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        DB::table('grupo_examen')->insert([
            'id_examen' => $exam->id_examen,
            'id_grupo' => $this->grupoPropioId,
        ]);
        app(RoomAssignmentService::class)->prepare((int) $exam->id_examen);
        $exam->forceFill(['estado' => Exam::EN_CURSO])->save();

        $this->postJson("/api/control-ingreso/examenes/{$exam->id_examen}/cerrar-ingreso-ordinario")
            ->assertOk()
            ->assertJsonPath('data.ingreso_ordinario_cerrado', true);
        $this->assertSame(Exam::EN_CURSO, $exam->fresh()->estado);
    }

    public function test_invitado_ve_sus_grupos_y_la_nomina_de_un_grupo_propio(): void
    {
        $this->getJson("/api/grupos/{$this->grupoPropioId}/estudiantes")->assertOk();
        $this->getJson("/api/grupos/{$this->grupoPropioId}")->assertOk();
    }

    public function test_invitado_habilita_un_auxiliar_para_su_examen_y_no_tiene_sugeridos(): void
    {
        $exam = $this->createExam();
        $assistant = $this->createAssistantAccount('202400001');

        $this->getJson("/api/docente/examenes/{$exam->id_examen}/auxiliares/sugeridos")
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $this->getJson('/api/docente/auxiliares/buscar?criterio=Auxiliar')->assertOk();

        $this->postJson("/api/docente/examenes/{$exam->id_examen}/auxiliares", ['id_usuario' => $assistant])
            ->assertSuccessful();

        $this->assertTrue(
            DB::table('examen_auxiliar')
                ->where('id_examen', $exam->id_examen)
                ->where('id_usuario', $assistant)
                ->exists()
        );
    }

    public function test_invitado_no_consulta_la_central_de_riesgo(): void
    {
        $this->getJson('/api/central-riesgo')->assertForbidden();
        $this->getJson('/api/central-riesgo/1')->assertForbidden();
        $this->getJson('/api/central-riesgo/1/evidencia')->assertForbidden();
    }

    public function test_invitado_no_gestiona_auxiliares_de_grupo(): void
    {
        $assistant = $this->createAssistantAccount('202400002');
        $group = $this->grupoPropioId;

        $this->getJson('/api/docente/auxiliares')->assertForbidden();
        $this->getJson('/api/docente/grupos')->assertForbidden();
        $this->getJson("/api/grupos/{$group}/auxiliares")->assertForbidden();
        $this->postJson("/api/docente/grupos/{$group}/auxiliares", ['id_usuario' => $assistant])->assertForbidden();
        $this->postJson("/api/docente/auxiliares/{$assistant}/grupos", ['grupos' => [$group]])->assertForbidden();
        $this->deleteJson("/api/docente/grupos/{$group}/auxiliares/{$assistant}")->assertForbidden();
    }

    public function test_un_docente_sigue_gestionando_auxiliares_de_grupo_y_la_central_de_riesgo(): void
    {
        $this->actAsTeacher($this->otroDocenteId);

        $this->getJson('/api/docente/auxiliares')->assertOk();
        $this->getJson('/api/docente/grupos')->assertOk();
        $this->getJson('/api/central-riesgo')->assertOk();
    }

    public function test_las_funciones_aun_sin_construir_solo_las_ejerce_el_docente(): void
    {
        $roles = app(UserRoleService::class);

        foreach (['report_assistant', 'special_cases', 'invite_teachers'] as $feature) {
            $this->assertFalse($roles->canUse($this->docenteId, $feature), "Invitado: {$feature}");
            $this->assertTrue($roles->canUse($this->otroDocenteId, $feature), "Docente: {$feature}");
        }
    }

    public function test_una_funcion_sin_definir_en_el_mapa_es_un_error_de_programacion(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(UserRoleService::class)->canUse($this->docenteId, 'inexistente');
    }

    private function createAssistantAccount(string $sis): string
    {
        $id = (string) \Illuminate\Support\Str::uuid();

        DB::table('usuario')->insert([
            'id_usuario' => $id,
            'nombre' => 'Aux',
            'apellido_paterno' => 'Auxiliar',
            'correo' => "aux.{$sis}@test.com",
            'contrasenia' => 'x',
            'cod_sis' => $sis,
            'estado' => 'ACTIVO',
        ]);
        $this->assignAuxiliarRole($id);

        return $id;
    }
}
