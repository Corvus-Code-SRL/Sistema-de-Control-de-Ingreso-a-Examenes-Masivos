<?php

namespace Tests\Feature\Incidents;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\IncidentTypeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AssignsIncidentRole;
use Tests\Concerns\SeedsInProgressExam;
use Tests\TestCase;

/**
 * El Auxiliar temporal (HU-067) reporta incidencias del examen en curso como un Auxiliar, siempre dentro de su
 * examen y su ambiente. El docente las revisa y la bitácora las firma con su cuenta, igual que las de un Auxiliar.
 */
class TemporaryAssistantInProgressIncidentTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsInProgressExam;
    use AssignsIncidentRole;

    private User $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedInProgressExam();
        $this->seed(IncidentTypeSeeder::class);
        Storage::fake('local');

        $this->temporary = User::query()->findOrFail($this->otroDocenteId);
        $this->temporary->forceFill(['cod_sis' => 'TMP1234'])->save();
        DB::table('usuario_rol')->where('id_usuario', $this->otroDocenteId)->update(['fecha_fin' => now()]);
        $this->assignRole($this->otroDocenteId, Role::AUXILIAR_TEMPORAL);
        $this->assignTo($this->progressExam->id_examen, $this->aulaId);
        $this->actingAs($this->temporary);
    }

    private function assignTo(int $examId, ?int $roomId): void
    {
        DB::table('examen_auxiliar')->insert([
            'id_examen' => $examId,
            'id_usuario' => $this->otroDocenteId,
            'id_usuario_docente_habilita' => $this->docenteId,
            'id_ambiente' => $roomId,
            'tipo' => 'TEMPORAL',
        ]);
    }

    private function url(): string
    {
        return $this->incidentUrl();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id_tipo_falta' => DB::table('tipo_falta')->where('nombre', 'Material no permitido')->value('id_falta'),
            'descripcion' => 'Usó un celular durante el examen sin autorización.',
            'id_ambiente' => $this->aulaId,
            'retirar' => false,
        ], $overrides);
    }

    public function test_ve_su_examen_y_sus_estudiantes_presentes(): void
    {
        $this->getJson('/api/incidencias/examenes')
            ->assertOk()
            ->assertJsonPath('data.0.id_examen', (int) $this->progressExam->id_examen);

        $this->getJson("/api/incidencias/examenes/{$this->progressExam->id_examen}/contexto")
            ->assertOk()
            ->assertJsonPath('data.estudiantes.0.id_estudiante', (int) $this->progressStudent->id_estudiante);

        $this->getJson("/api/examenes/{$this->progressExam->id_examen}/en-curso")
            ->assertOk()
            ->assertJsonPath('data.incidencias_habilitadas', true);
    }

    public function test_reporta_una_incidencia_y_puede_retirar_al_estudiante(): void
    {
        $this->postJson($this->url(), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.origen', 'EN_CURSO')
            ->assertJsonPath('data.estado', 'PENDIENTE');

        $this->postJson($this->url(), $this->payload(['retirar' => true]))->assertCreated();

        $this->assertDatabaseHas('reporte_estudiante', [
            'id_usuario_reportante' => $this->otroDocenteId,
            'origen' => 'EN_CURSO',
        ]);
        $this->assertNotNull(DB::table('examen_estudiante')
            ->where('id_examen', $this->progressExam->id_examen)
            ->where('id_estudiante', $this->progressStudent->id_estudiante)
            ->value('expulsado_en'));
    }

    public function test_la_bitacora_lo_registra_como_autor(): void
    {
        $this->postJson($this->url(), $this->payload())->assertCreated();

        $this->assertDatabaseHas('log', [
            'id_usuario' => $this->otroDocenteId,
            'tabla_afectada' => 'reporte_estudiante',
        ]);
    }

    public function test_el_docente_ve_al_reportante_con_su_nombre_y_su_rol(): void
    {
        $id = $this->postJson($this->url(), $this->payload())->assertCreated()->json('data.id_reporte_est');

        $this->actingAs(User::query()->findOrFail($this->docenteId));

        $this->getJson("/api/docente/incidencias/estudiante-{$id}")
            ->assertOk()
            ->assertJsonPath('data.reportante.rol', Role::AUXILIAR_TEMPORAL)
            ->assertJsonPath(
                'data.reportante.nombre_completo',
                trim($this->temporary->nombre . ' ' . $this->temporary->apellido_paterno)
            );
    }

    public function test_no_reporta_en_otro_ambiente_de_su_examen(): void
    {
        $this->postJson($this->url(), $this->payload(['id_ambiente' => $this->otraAulaId]))->assertStatus(409);
        $this->assertSame(0, DB::table('reporte_estudiante')->count());
    }

    public function test_no_reporta_ni_consulta_otro_examen(): void
    {
        $other = $this->createExam([], [$this->aulaId]);

        $this->getJson("/api/incidencias/examenes/{$other->id_examen}/contexto")->assertForbidden();
        $this->postJson(
            "/api/examenes/{$other->id_examen}/estudiantes/{$this->progressStudent->id_estudiante}/incidencias",
            $this->payload()
        )->assertForbidden();
    }

    public function test_no_revisa_incidencias_ni_consulta_la_central_de_riesgo(): void
    {
        $this->getJson('/api/docente/incidencias')->assertForbidden();
        $this->getJson('/api/central-riesgo')->assertForbidden();
    }
}
