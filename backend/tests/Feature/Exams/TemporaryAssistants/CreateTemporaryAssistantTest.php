<?php

namespace Tests\Feature\Exams\TemporaryAssistants;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamAssistant;
use App\Models\ExamInvitation;
use App\Models\Role;
use App\Models\TemporaryAssistant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067, criterios 1 a 4: el docente dueño crea un auxiliar temporal con nombres, apellidos y CI, el sistema le
 * asigna el ambiente y le entrega un código TMP y una contraseña generada, una sola vez.
 */
class CreateTemporaryAssistantTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private function url(Exam $exam): string
    {
        return "/api/examenes/{$exam->id_examen}/auxiliares-temporales";
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nombre' => 'Rosa María',
            'apellidos' => 'Aguilar Peña',
            'ci' => '8456123',
            'telefono' => '70123456',
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->actAsTeacher($this->docenteId);
    }

    public function test_criterio_4_crea_la_cuenta_con_codigo_tmp_y_contrasena_generada(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $response = $this->postJson($this->url($exam), $this->payload())->assertCreated();

        $response->assertJsonPath('data.nombre_completo', 'Rosa María Aguilar Peña')
            ->assertJsonMissingPath('data.ci')
            ->assertJsonPath('data.id_ambiente', $this->aulaId);
        $this->assertMatchesRegularExpression('/^TMP[0-9]{4}$/', $response->json('data.cod_sis'));
        $this->assertSame(10, strlen($response->json('data.contrasenia')));

        $user = User::where('cod_sis', $response->json('data.cod_sis'))->firstOrFail();

        $this->assertTrue(Hash::check($response->json('data.contrasenia'), $user->contrasenia));
        $this->assertSame(User::ESTADO_ACTIVO, $user->estado);
        $this->assertFalse((bool) $user->debe_cambiar_contrasenia);
        $this->assertSame(strtolower($user->cod_sis) . '@temporal.sciem.invalid', $user->correo);
        $this->assertSame(
            Role::AUXILIAR_TEMPORAL,
            $user->activeRoles()->sole()->nombre_rol
        );
    }

    public function test_la_respuesta_con_la_contrasena_generada_no_se_cachea(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $response = $this->postJson($this->url($exam), $this->payload())->assertCreated();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertHeader('Pragma', 'no-cache');
    }

    public function test_deja_la_habilitacion_temporal_con_su_ambiente_y_el_perfil(): void
    {
        $exam = $this->createExam([], [$this->aulaId, $this->otraAulaId]);

        $id = $this->postJson($this->url($exam), $this->payload(['id_ambiente' => $this->otraAulaId]))
            ->assertCreated()
            ->json('data.id_usuario');

        $enablement = ExamAssistant::forExamAndAssistant($exam->id_examen, $id)->sole();

        $this->assertSame(ExamAssistant::TYPE_TEMPORARY, $enablement->tipo);
        $this->assertSame($this->otraAulaId, $enablement->id_ambiente);
        $this->assertSame($this->docenteId, (string) $enablement->id_usuario_docente_habilita);

        $profile = TemporaryAssistant::findOrFail($id);

        $this->assertSame((int) $exam->id_examen, $profile->id_examen);
        $this->assertSame('70123456', $profile->telefono);
        $this->assertNull($profile->fecha_fin);
    }

    public function test_criterio_3_con_un_solo_ambiente_se_asigna_automaticamente(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $this->postJson($this->url($exam), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.id_ambiente', $this->aulaId);
    }

    public function test_criterio_3_con_varios_ambientes_hay_que_elegir_uno(): void
    {
        $exam = $this->createExam([], [$this->aulaId, $this->otraAulaId]);

        $this->postJson($this->url($exam), $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_ambiente'])
            ->assertJsonPath('errors.id_ambiente.0', 'Debe elegir el ambiente del auxiliar temporal.');

        $this->assertSame(0, TemporaryAssistant::count());
    }

    public function test_el_ambiente_debe_ser_de_este_examen(): void
    {
        $exam = $this->createExam([], [$this->aulaId, $this->otraAulaId]);

        $this->postJson($this->url($exam), $this->payload(['id_ambiente' => $this->aulaInactivaId]))
            ->assertStatus(422)
            ->assertJsonPath('errors.id_ambiente.0', 'El ambiente seleccionado no pertenece a este examen.');
    }

    /** @dataProvider invalidFields */
    public function test_criterio_2_valida_cada_campo_y_no_crea_la_cuenta(array $override, string $field): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $users = User::count();

        $this->postJson($this->url($exam), $this->payload($override))
            ->assertStatus(422)
            ->assertJsonValidationErrors([$field]);

        $this->assertSame($users, User::count());
        $this->assertSame(0, TemporaryAssistant::count());
        $this->assertSame(0, ExamAssistant::where('tipo', ExamAssistant::TYPE_TEMPORARY)->count());
    }

    public function invalidFields(): array
    {
        return [
            'nombres vacíos' => [['nombre' => ''], 'nombre'],
            'nombres con dígitos' => [['nombre' => 'Rosa 2'], 'nombre'],
            'nombres demasiado largos' => [['nombre' => str_repeat('a', 51)], 'nombre'],
            'apellidos vacíos' => [['apellidos' => '  '], 'apellidos'],
            'apellidos demasiado largos' => [['apellidos' => str_repeat('a', 61)], 'apellidos'],
            'CI vacío' => [['ci' => ''], 'ci'],
            'CI con formato inválido' => [['ci' => 'abc'], 'ci'],
            'teléfono con letras' => [['telefono' => '70abc'], 'telefono'],
        ];
    }

    public function test_el_telefono_es_opcional(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $id = $this->postJson($this->url($exam), $this->payload(['telefono' => '']))
            ->assertCreated()
            ->json('data.id_usuario');

        $this->assertNull(TemporaryAssistant::findOrFail($id)->telefono);
    }

    public function test_no_se_repite_el_ci_en_el_mismo_examen_pero_si_hay_varios_temporales(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $this->postJson($this->url($exam), $this->payload())->assertCreated();
        $this->postJson($this->url($exam), $this->payload(['ci' => '9000111']))->assertCreated();

        $this->postJson($this->url($exam), $this->payload(['nombre' => 'Otra']))
            ->assertStatus(422)
            ->assertJsonPath('errors.ci.0', 'Ya hay un auxiliar temporal vigente con este CI en el examen.');

        $this->assertSame(2, TemporaryAssistant::count());

        $other = $this->createExam(['nombre_examen' => 'Otro examen'], [$this->aulaId]);
        $this->postJson($this->url($other), $this->payload())->assertCreated();
    }

    public function test_la_contrasena_nunca_llega_a_la_bitacora_ni_se_guarda_en_claro(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        $password = $this->postJson($this->url($exam), $this->payload())
            ->assertCreated()
            ->json('data.contrasenia');

        $audit = AuditLog::query()->where('tabla_afectada', 'auxiliar_temporal')->sole();

        $this->assertSame($this->docenteId, $audit->id_usuario);
        $this->assertSame(
            ['cod_sis', 'estado', 'id_ambiente', 'id_examen', 'id_usuario'],
            collect(array_keys((array) $audit->nuevo_valor))->sort()->values()->all()
        );
        $this->assertStringNotContainsString($password, json_encode(AuditLog::all()->toArray()));
        $this->assertSame(0, DB::table('usuario')->where('contrasenia', $password)->count());
        $this->assertSame(0, DB::table('auxiliar_temporal')->where('ci_hmac', $password)->count());
        $this->assertDatabaseHas('auxiliar_temporal', ['ci_hmac' => $this->ciHash('8456123')]);
    }

    public function test_solo_el_docente_dueno_crea_y_un_colaborador_recibe_403(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);

        ExamInvitation::create([
            'id_examen' => $exam->id_examen,
            'id_docente_creador' => $this->docenteId,
            'id_docente_invitado' => $this->otroDocenteId,
            'fecha_invitacion' => now(),
            'fecha_respuesta' => now(),
            'estado' => ExamInvitation::ACEPTADA,
        ]);

        $this->actAsTeacher($this->otroDocenteId);

        $this->postJson($this->url($exam), $this->payload())->assertForbidden();
        $this->getJson($this->url($exam))->assertForbidden();
        $this->assertSame(0, TemporaryAssistant::count());
    }

    public function test_una_cuenta_sin_rol_docente_o_un_temporal_no_crean(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $temporary = $this->createTemporaryAssistant((int) $exam->id_examen);

        foreach ([$this->mariaId, $temporary->id_usuario] as $userId) {
            $this->actAsUserId($userId);
            $this->postJson($this->url($exam), $this->payload())->assertForbidden();
        }

        $this->assertSame(1, TemporaryAssistant::count());
    }

    /** @dataProvider endedStates */
    public function test_un_examen_finalizado_o_cancelado_responde_409(string $state): void
    {
        $exam = $this->createExam(['estado' => $state], [$this->aulaId]);

        $this->postJson($this->url($exam), $this->payload())
            ->assertStatus(409)
            ->assertJsonPath('message', 'El examen ya terminó. No se pueden crear ni modificar auxiliares temporales.');

        $this->assertSame(0, TemporaryAssistant::count());
    }

    public function endedStates(): array
    {
        return [[Exam::FINALIZADO], [Exam::CANCELADO]];
    }

    public function test_un_examen_en_curso_si_admite_auxiliares_temporales(): void
    {
        $exam = $this->createExam(['estado' => Exam::EN_CURSO], [$this->aulaId]);

        $this->postJson($this->url($exam), $this->payload())->assertCreated();
    }

    public function test_no_se_puede_agregar_a_un_grupo_ni_cambiar_su_rol(): void
    {
        $exam = $this->createExam([], [$this->aulaId]);
        $id = $this->postJson($this->url($exam), $this->payload())->assertCreated()->json('data.id_usuario');

        $this->putJson("/api/examenes/{$exam->id_examen}/auxiliares/{$id}/ambiente", [
            'id_ambiente' => $this->aulaId,
        ])->assertNotFound();

        $this->getJson("/api/examenes/{$exam->id_examen}/auxiliares")
            ->assertOk()
            ->assertJsonCount(0, 'data.auxiliares');
    }
}
