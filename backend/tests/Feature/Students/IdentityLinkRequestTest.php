<?php

namespace Tests\Feature\Students;

use App\Mail\IdentityRegistrationLinkMail;
use App\Models\IdentityLink;
use App\Services\Academic\IdentityLinkDispatchService;
use App\Support\Identity\IdentityToken;
use Database\Seeders\ActionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsAcademicCatalog;
use Tests\Concerns\SeedsIdentityLinks;
use Tests\TestCase;

/**
 * HU-070 · Solicitar registro previo: el docente encola los enlaces de su nómina y el planificador los envía.
 */
class IdentityLinkRequestTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAcademicCatalog;
    use SeedsIdentityLinks;

    /** @var array<string, int> */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(ActionSeeder::class);
        $this->seedAcademicCatalog();

        $group = $this->grupoPropioId;
        $this->students = [
            'pendiente' => $this->createStudentInGroup($group, '202240019', ['nombre' => 'Diego', 'apellido_paterno' => 'Mamani']),
            'registrado' => $this->createStudentInGroup($group, '202312345', ['nombre' => 'José', 'apellido_paterno' => 'Pérez']),
            'vigente' => $this->createStudentInGroup($group, '202198765', ['nombre' => 'María', 'apellido_paterno' => 'Núñez']),
            'vencido' => $this->createStudentInGroup($group, '202210443', ['nombre' => 'Camila', 'apellido_paterno' => 'Álvarez']),
            'error' => $this->createStudentInGroup($group, '202305512', [
                'nombre' => 'Bruno', 'apellido_paterno' => 'Lara', 'correo_institucional' => 'Bruno.Lara@umss.edu',
            ]),
        ];

        $this->createIdentityLink($this->students['registrado'], $group, $this->docenteId, IdentityLink::USED);
        $this->createIdentityLink($this->students['vigente'], $group, $this->otroDocenteId);
        $this->createIdentityLink($this->students['vencido'], $group, $this->docenteId, IdentityLink::SENT, now()->subDay()->toDateTimeString());
        $this->createIdentityLink($this->students['error'], $group, $this->docenteId, IdentityLink::SEND_ERROR);
    }

    private function summary(?int $groupId = null): TestResponse
    {
        return $this->getJson('/api/grupos/' . ($groupId ?? $this->grupoPropioId) . '/registro-identidad');
    }

    private function requestLinks(?int $groupId = null): TestResponse
    {
        return $this->postJson('/api/grupos/' . ($groupId ?? $this->grupoPropioId) . '/registro-identidad/enlaces');
    }

    private function row(TestResponse $response, string $key): array
    {
        return collect($response->json('data.estudiantes'))->firstWhere('id_estudiante', $this->students[$key]);
    }

    private function openLink(string $key): ?object
    {
        return DB::table('enlace_registro_identidad')
            ->where('id_estudiante', $this->students[$key])
            ->whereIn('estado', IdentityLink::OPEN)
            ->first();
    }

    public function test_lista_solo_los_grupos_del_docente_en_el_periodo_vigente(): void
    {
        $ids = collect($this->getJson('/api/registro-previo/grupos')->assertOk()->json('data'))->pluck('id_grupo');

        $this->assertContains($this->grupoPropioId, $ids);
        $this->assertNotContains($this->grupoAjenoId, $ids);
        $this->assertNotContains($this->grupoPeriodoAnteriorId, $ids);
    }

    // CA-1 · CA-2 · CA-7
    public function test_el_resumen_muestra_estados_y_correo_sin_ci_fotos_ni_enlaces(): void
    {
        $response = $this->summary()->assertOk();

        $response->assertJsonPath('data.vigencia_dias', 7)
            ->assertJsonPath('data.totales.nomina', 5)
            ->assertJsonPath('data.totales.REGISTRADO', 1)
            ->assertJsonPath('data.totales.ENLACE_VIGENTE', 1)
            ->assertJsonPath('data.totales.PENDIENTE', 2)
            ->assertJsonPath('data.totales.ERROR_ENVIO', 1)
            ->assertJsonPath('data.totales.a_enviar', 2)
            ->assertJsonPath('data.totales.a_reintentar', 1);

        $this->assertSame('202240019@est.umss.edu', $this->row($response, 'pendiente')['correo_destino']);
        $this->assertSame('bruno.lara@umss.edu', $this->row($response, 'error')['correo_destino']);
        $this->assertSame('PENDIENTE', $this->row($response, 'vencido')['estado'], 'Un enlace vencido vuelve a «Pendiente».');
        $this->assertTrue($this->row($response, 'vencido')['enlace_vencido']);
        $this->assertTrue($this->row($response, 'vigente')['solicitado_por_otro']);
        $this->assertSame('Mamani Rojas, Diego', $this->row($response, 'pendiente')['nombre_completo']);

        $json = $response->getContent();
        foreach (['"ci"', 'ci_hmac', 'foto', 'token', '/registro-identidad/'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $json);
        }
    }

    // CA-6
    public function test_una_nomina_ajena_responde_403_y_no_encola_nada(): void
    {
        $other = $this->createStudentInGroup($this->grupoAjenoId, '202299999');

        $this->summary($this->grupoAjenoId)->assertForbidden()->assertJsonPath('message', 'No tiene permiso sobre esta nómina.');
        $this->requestLinks($this->grupoAjenoId)->assertForbidden()->assertJsonPath('message', 'No tiene permiso sobre esta nómina.');
        $this->requestLinks(999999999)->assertForbidden();

        $this->assertSame(0, DB::table('enlace_registro_identidad')->where('id_estudiante', $other)->count());
    }

    public function test_un_auxiliar_o_un_invitado_sin_docencia_no_entra(): void
    {
        $this->actAsGuest();

        $this->summary()->assertUnauthorized();
    }

    // CA-3 · CA-4
    public function test_encola_pendientes_y_reintentos_y_omite_registrados_y_vigentes(): void
    {
        $response = $this->requestLinks()->assertCreated();

        $response->assertJsonPath('data.encolados', 2)
            ->assertJsonPath('data.reintentos', 1)
            ->assertJsonPath('data.omitidos_registrados', 1)
            ->assertJsonPath('data.omitidos_vigentes', 1)
            ->assertJsonPath('mensaje', '3 enlaces en cola.');

        foreach (['pendiente', 'vencido', 'error'] as $key) {
            $open = $this->openLink($key);
            $this->assertSame(IdentityLink::PENDING, $open->estado, $key);
            $this->assertNull($open->token_hash, 'El token se genera al enviar, no al encolar.');
        }

        $this->assertNull($this->openLink('registrado'));
        $this->assertNotNull($this->row($this->summary(), 'registrado')['registrado_en']);
        $this->assertSame(1, DB::table('enlace_registro_identidad')->where('id_estudiante', $this->students['vigente'])->count());
        $this->assertSame(1, DB::table('enlace_registro_identidad')
            ->where('id_estudiante', $this->students['vencido'])->where('estado', IdentityLink::EXPIRED)->count());
        $this->assertSame(1, DB::table('enlace_registro_identidad')
            ->where('id_estudiante', $this->students['error'])->where('estado', IdentityLink::REVOKED)->count());

        Mail::assertNothingSent();
    }

    public function test_pedirlo_dos_veces_no_duplica_y_sin_pendientes_responde_422(): void
    {
        $this->requestLinks()->assertCreated();

        $this->requestLinks()
            ->assertStatus(422)
            ->assertJsonPath('message', 'No hay estudiantes pendientes de enlace en esta nómina.');

        $this->assertSame(3, DB::table('enlace_registro_identidad')->where('estado', IdentityLink::PENDING)->count());
    }

    // Decisión 1.3: el registro es por período; uno de un período anterior no cuenta.
    public function test_un_registro_de_otro_periodo_no_cuenta_como_registrado(): void
    {
        DB::table('enlace_registro_identidad')->where('id_estudiante', $this->students['registrado'])->update([
            'id_gestion_periodo' => $this->periodoAnteriorId,
        ]);

        $this->assertSame('PENDIENTE', $this->row($this->summary(), 'registrado')['estado']);
        $this->requestLinks()->assertCreated()->assertJsonPath('data.encolados', 3);
    }

    // CA-5
    public function test_un_solo_enlace_abierto_por_estudiante_aunque_lo_pidan_dos_docentes(): void
    {
        DB::table('grupo')->where('id_grupo', $this->grupoAjenoId)->update(['id_gestion_periodo' => $this->periodoActivoId]);
        DB::table('grupo_estudiante')->insert([
            'id_grupo' => $this->grupoAjenoId,
            'id_estudiante' => $this->students['pendiente'],
            'fecha_inscripcion' => '2026-02-15',
            'estado' => 'ACTIVO',
        ]);
        $this->requestLinks()->assertCreated();

        $this->actAsTeacher($this->otroDocenteId);
        $this->postJson("/api/grupos/{$this->grupoAjenoId}/registro-identidad/enlaces")->assertStatus(422);

        $this->assertSame(1, DB::table('enlace_registro_identidad')
            ->where('id_estudiante', $this->students['pendiente'])->whereIn('estado', IdentityLink::OPEN)->count());
    }

    public function test_la_base_impide_dos_enlaces_abiertos_del_mismo_estudiante(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        $this->createIdentityLink($this->students['vigente'], $this->grupoPropioId, $this->docenteId, IdentityLink::PENDING);
    }

    public function test_la_solicitud_queda_en_la_bitacora_sin_datos_de_estudiantes(): void
    {
        $this->requestLinks()->assertCreated();

        $log = DB::table('log')->where('tabla_afectada', 'enlace_registro_identidad')->first();
        $this->assertSame($this->docenteId, $log->id_usuario);
        $this->assertEquals([
            'id_grupo' => $this->grupoPropioId,
            'encolados' => 2,
            'reintentos' => 1,
            'omitidos_registrados' => 1,
            'omitidos_vigentes' => 1,
        ], json_decode($log->nuevo_valor, true));
    }

    // CA-8: el planificador envía, genera el token y fija 7 días.
    public function test_el_envio_genera_el_token_al_despachar_y_marca_enviado(): void
    {
        $this->requestLinks()->assertCreated();

        $result = app(IdentityLinkDispatchService::class)->dispatchBatch();

        $this->assertSame(['enviados' => 3, 'errores' => 0, 'en_revision' => 0], $result);
        Mail::assertSent(IdentityRegistrationLinkMail::class, 3);
        Mail::assertSent(IdentityRegistrationLinkMail::class, function (IdentityRegistrationLinkMail $mail): bool {
            return $mail->hasTo('202240019@est.umss.edu');
        });
        Mail::assertSent(IdentityRegistrationLinkMail::class, function (IdentityRegistrationLinkMail $mail): bool {
            return $mail->hasTo('bruno.lara@umss.edu');
        });

        $link = $this->openLink('pendiente');
        $this->assertSame(IdentityLink::SENT, $link->estado);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $link->token_hash);
        $this->assertSame(
            7 * 24 * 3600,
            Carbon::parse($link->fecha_envio)->diffInSeconds(Carbon::parse($link->vence_en)),
            'La vigencia de 7 días empieza al enviar.'
        );
    }

    public function test_el_correo_lleva_un_token_valido_para_el_formulario(): void
    {
        $this->requestLinks()->assertCreated();
        app(IdentityLinkDispatchService::class)->dispatchBatch();

        $urls = [];
        Mail::assertSent(IdentityRegistrationLinkMail::class, function (IdentityRegistrationLinkMail $mail) use (&$urls): bool {
            $urls[] = $mail->url;

            return true;
        });

        $this->assertCount(3, $urls);
        foreach ($urls as $url) {
            $this->assertStringStartsWith('http://localhost:5173/registro-identidad/', $url);
            $token = substr($url, strlen('http://localhost:5173/registro-identidad/'));

            // El correo lleva el token; la base, solo su SHA-256, de un enlace ENVIADO.
            $this->assertTrue(IdentityToken::isWellFormed($token));
            $this->assertSame(IdentityLink::SENT, DB::table('enlace_registro_identidad')
                ->where('token_hash', IdentityToken::hash($token))->value('estado'));
            $this->assertSame(0, DB::table('enlace_registro_identidad')->where('token_hash', $token)->count());
        }
    }

    public function test_respeta_el_tope_por_minuto_y_por_dia(): void
    {
        config(['sciem.registro_identidad.correos_por_minuto' => 2]);
        $this->requestLinks()->assertCreated();

        $this->assertSame(2, app(IdentityLinkDispatchService::class)->dispatchBatch()['enviados']);
        $this->assertSame(1, DB::table('enlace_registro_identidad')->where('estado', IdentityLink::PENDING)->count());

        config(['sciem.registro_identidad.correos_por_dia' => 2]);
        $this->assertSame(0, app(IdentityLinkDispatchService::class)->dispatchBatch()['enviados']);
    }

    public function test_si_el_servidor_de_correo_falla_queda_error_de_envio(): void
    {
        $this->requestLinks()->assertCreated();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP no disponible'));

        $result = app(IdentityLinkDispatchService::class)->dispatchBatch();

        $this->assertSame(0, $result['enviados']);
        $this->assertSame(3, $result['errores']);
        $this->assertSame(3, DB::table('enlace_registro_identidad')->where('estado', IdentityLink::SEND_ERROR)->count());
    }

    public function test_el_fallo_de_envio_no_registra_correos_ni_tokens_en_el_log(): void
    {
        $this->requestLinks()->assertCreated();
        $leaked = 'TOKEN-FILTRADO-abc123';
        Mail::shouldReceive('to')->andReturnUsing(function (string $recipient) use ($leaked): void {
            throw new \RuntimeException("Rechazado {$recipient} con el enlace {$leaked}");
        });
        $entries = [];
        Log::listen(function (MessageLogged $event) use (&$entries): void {
            $entries[] = $event->message . ' ' . json_encode($event->context);
        });

        app(IdentityLinkDispatchService::class)->dispatchBatch();

        $log = implode("
", $entries);
        $this->assertStringContainsString('RuntimeException', $log);
        $this->assertStringNotContainsStringIgnoringCase('bruno.lara@umss.edu', $log);
        $this->assertStringNotContainsStringIgnoringCase('@est.umss.edu', $log);
        $this->assertStringNotContainsString($leaked, $log);
        $this->assertStringNotContainsString('Rechazado', $log);
        $linkId = (int) DB::table('enlace_registro_identidad')
            ->where('id_estudiante', $this->students['pendiente'])->value('id_enlace');
        $this->assertStringContainsString('"id_enlace":' . $linkId, $log);
        $this->assertSame(3, DB::table('enlace_registro_identidad')->where('estado', IdentityLink::SEND_ERROR)->count());
    }

    public function test_un_envio_cortado_pasa_a_revision_y_no_se_reenvia_solo(): void
    {
        $this->requestLinks()->assertCreated();
        $link = $this->openLink('pendiente');
        DB::table('enlace_registro_identidad')->where('id_enlace', $link->id_enlace)->update([
            'token_hash' => IdentityToken::generate()['hash'],
            'fecha_envio' => now()->subMinutes(30),
            'vence_en' => now()->addDays(7),
        ]);

        $result = app(IdentityLinkDispatchService::class)->dispatchBatch();

        $this->assertSame(1, $result['en_revision']);
        $this->assertSame(2, $result['enviados']);
        $this->assertSame(IdentityLink::NEEDS_REVIEW, $this->openLink('pendiente')->estado);
        $this->assertSame('REQUIERE_REVISION', $this->row($this->summary(), 'pendiente')['estado']);

        // El reenvío explícito revoca el anterior y encola uno nuevo.
        $this->requestLinks()->assertCreated()->assertJsonPath('data.reintentos', 1);
        $this->assertSame(IdentityLink::PENDING, $this->openLink('pendiente')->estado);
    }

    public function test_un_enlace_revocado_mientras_sale_el_correo_no_vuelve_a_enviado(): void
    {
        $this->requestLinks()->assertCreated();
        Mail::shouldReceive('to')->andReturnUsing(function () {
            DB::table('enlace_registro_identidad')->where('estado', IdentityLink::PENDING)->whereNotNull('token_hash')
                ->update(['estado' => IdentityLink::REVOKED]);

            return new class {
                public function send(): void
                {
                }
            };
        });

        app(IdentityLinkDispatchService::class)->dispatchBatch();

        $this->assertSame(0, DB::table('enlace_registro_identidad')
            ->whereIn('id_estudiante', [$this->students['pendiente'], $this->students['vencido'], $this->students['error']])
            ->where('estado', IdentityLink::SENT)
            ->count());
    }

    // CA-9: no toca la habilitación del examen.
    public function test_no_cambia_la_habilitacion_de_los_estudiantes(): void
    {
        $before = DB::table('examen_estudiante')->count();
        $students = DB::table('estudiante')->orderBy('id_estudiante')->get()->toArray();

        $this->requestLinks()->assertCreated();
        app(IdentityLinkDispatchService::class)->dispatchBatch();

        $this->assertSame($before, DB::table('examen_estudiante')->count());
        $this->assertEquals($students, DB::table('estudiante')->orderBy('id_estudiante')->get()->toArray());
    }

    public function test_el_planificador_envia_cada_minuto(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'send-identity-links');

        $this->assertNotNull($event, 'Falta la tarea programada send-identity-links.');
        $this->assertSame('* * * * *', $event->expression);
    }
}
