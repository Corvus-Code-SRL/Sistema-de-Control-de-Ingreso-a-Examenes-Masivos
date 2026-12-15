<?php

namespace Tests\Feature\Academic;

use App\Models\Role;
use App\Support\RecordStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsAssistantManagement;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * «Mis grupos» de solo lectura del Auxiliar: lista, detalle y nómina de los grupos a los que está
 * incorporado, sin CI ni ninguna escritura.
 */
class AssistantGroupsReadOnlyTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAssistantManagement;
    use SeedsSecurityAccounts;

    private string $assistantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
        $this->seedAssistantManagement();
        $this->assistantId = $this->createAssistant('Ana', '202400001');
        $this->putInGroup($this->assistantId, $this->grupoPropioId);
    }

    public function test_lista_solo_sus_grupos_del_periodo_vigente(): void
    {
        // Un grupo de periodo anterior y otro del período vigente donde no está incorporado.
        $this->putInGroup($this->assistantId, $this->grupoPeriodoAnteriorId);

        $this->actAsUserId($this->assistantId);

        $response = $this->getJson('/api/auxiliar/grupos')->assertOk()->assertJsonCount(1, 'data');

        $response->assertJsonPath('data.0.grupo.id_grupo', $this->grupoPropioId)
            ->assertJsonPath('data.0.grupo.es_mio', false)
            ->assertJsonPath('data.0.materia.id_materia', $this->calculoId)
            ->assertJsonPath('data.0.materia.carrera.id_carrera', $this->sistemasId);
    }

    public function test_un_grupo_del_que_lo_quitaron_ya_no_aparece(): void
    {
        DB::table('grupo_auxiliar')
            ->where('id_usuario', $this->assistantId)
            ->update(['estado' => RecordStatus::INACTIVE]);

        $this->actAsUserId($this->assistantId);

        $this->getJson('/api/auxiliar/grupos')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_auxiliar_temporal_el_docente_y_el_administrador_reciben_403_en_la_lista(): void
    {
        $temporary = $this->createAccount(Role::AUXILIAR_TEMPORAL);
        $this->putInGroup($temporary->id_usuario, $this->grupoPropioId);

        $this->actAs($temporary);
        $this->getJson('/api/auxiliar/grupos')->assertForbidden();

        $this->actAsTeacher($this->docenteId);
        $this->getJson('/api/auxiliar/grupos')->assertForbidden();

        $this->actAsUserId($this->administratorId);
        $this->getJson('/api/auxiliar/grupos')->assertForbidden();
    }

    public function test_sin_token_la_lista_responde_401(): void
    {
        $this->actAsGuest();

        $this->getJson('/api/auxiliar/grupos')->assertUnauthorized();
    }

    public function test_lee_el_detalle_y_marca_el_grupo_como_solo_lectura(): void
    {
        $this->actAsUserId($this->assistantId);

        $this->getJson("/api/grupos/{$this->grupoPropioId}")
            ->assertOk()
            ->assertJsonPath('data.grupo.id_grupo', $this->grupoPropioId)
            ->assertJsonPath('data.grupo.es_mio', false)
            ->assertJsonPath('meta.solo_lectura', true);
    }

    public function test_el_docente_dueno_no_ve_su_grupo_como_solo_lectura(): void
    {
        $this->actAsTeacher($this->docenteId);

        $this->getJson("/api/grupos/{$this->grupoPropioId}")
            ->assertOk()
            ->assertJsonPath('data.grupo.es_mio', true)
            ->assertJsonPath('meta.solo_lectura', false);
    }

    public function test_lee_la_nomina_sin_ci_ni_contacto(): void
    {
        $this->enrollStudents($this->grupoPropioId, 2);
        $this->actAsUserId($this->assistantId);

        $response = $this->getJson("/api/grupos/{$this->grupoPropioId}/estudiantes")
            ->assertOk()
            ->assertJsonPath('meta.total_inscritos', 2);

        foreach ($response->json('data') as $student) {
            $this->assertSame(
                ['apellido_materno', 'apellido_paterno', 'carrera', 'cod_sis', 'id_estudiante', 'nombre'],
                $this->sortedKeys($student)
            );
        }

        $this->assertStringNotContainsString('ci', strtolower(implode(',', array_keys($response->json('data.0')))));
    }

    public function test_un_grupo_donde_no_esta_incorporado_responde_403_en_detalle_y_nomina(): void
    {
        $this->actAsUserId($this->assistantId);

        $this->getJson("/api/grupos/{$this->grupoAjenoId}")->assertForbidden();
        $this->getJson("/api/grupos/{$this->grupoAjenoId}/estudiantes")->assertForbidden();
        $this->getJson("/api/grupos/{$this->segundoGrupoPropioId}")->assertForbidden();
    }

    public function test_un_grupo_inexistente_responde_404(): void
    {
        $this->actAsUserId($this->assistantId);

        $this->getJson('/api/grupos/999999')->assertNotFound();
    }

    public function test_el_auxiliar_temporal_no_lee_un_grupo_aunque_figure_en_el(): void
    {
        $temporary = $this->createAccount(Role::AUXILIAR_TEMPORAL);
        $this->putInGroup($temporary->id_usuario, $this->grupoPropioId);
        $this->actAs($temporary);

        $this->getJson("/api/grupos/{$this->grupoPropioId}")->assertForbidden();
        $this->getJson("/api/grupos/{$this->grupoPropioId}/estudiantes")->assertForbidden();
    }

    public function test_el_auxiliar_no_abre_los_examenes_ni_los_auxiliares_del_grupo(): void
    {
        $this->actAsUserId($this->assistantId);

        $this->getJson("/api/grupos/{$this->grupoPropioId}/examenes")->assertForbidden();
        $this->getJson("/api/grupos/{$this->grupoPropioId}/auxiliares")->assertForbidden();
    }

    public function test_toda_escritura_sobre_el_grupo_responde_403_y_no_cambia_nada(): void
    {
        $other = $this->createAssistant('Bruno', '202400002');
        $before = $this->snapshot();

        $this->actAsUserId($this->assistantId);

        $writes = [
            ['POST', '/api/grupos', ['num_grupo' => '9']],
            ['PUT', "/api/grupos/{$this->grupoPropioId}", ['num_grupo' => '9']],
            ['POST', "/api/grupos/{$this->grupoPropioId}/nomina/preview", []],
            ['POST', "/api/grupos/{$this->grupoPropioId}/nomina/confirm", []],
            ['POST', "/api/grupos/{$this->grupoPropioId}/registro-identidad/enlaces", []],
            ['POST', "/api/docente/grupos/{$this->grupoPropioId}/auxiliares", ['id_usuario' => $other]],
            ['DELETE', "/api/docente/grupos/{$this->grupoPropioId}/auxiliares/{$this->assistantId}", []],
        ];

        foreach ($writes as [$method, $url, $body]) {
            $this->json($method, $url, $body)->assertForbidden();
        }

        $this->assertSame($before, $this->snapshot());
    }

    /** @return array<int, string> */
    private function sortedKeys(array $row): array
    {
        $keys = array_keys($row);
        sort($keys);

        return $keys;
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'grupos' => DB::table('grupo')->orderBy('id_grupo')->get()->map(fn ($row) => (array) $row)->all(),
            'auxiliares' => DB::table('grupo_auxiliar')->orderBy('id_usuario')->orderBy('id_grupo')->get()
                ->map(fn ($row) => (array) $row)->all(),
            'inscritos' => DB::table('grupo_estudiante')->count(),
        ];
    }
}
