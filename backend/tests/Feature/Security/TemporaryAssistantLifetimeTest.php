<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\TemporaryAssistant;
use App\Models\User;
use App\Services\Security\TemporaryAssistantExpiryService;
use App\Services\Security\TemporaryAssistantLifetime;
use App\Support\SystemActor;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * HU-067, criterio 7: la cuenta temporal vence a las 23:59:59 (America/La_Paz) del día del examen. Desde entonces no
 * inicia sesión, un token vigente se rechaza y la tarea programada la deja cerrada con su constancia en la bitácora.
 *
 * Las horas de las pruebas están en UTC: el vencimiento del 1/12/2026 en La Paz es 2026-12-02 03:59:59 UTC.
 */
class TemporaryAssistantLifetimeTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private const EXAM_DAY = '2026-12-01';
    private const LAST_VALID_INSTANT = '2026-12-02 03:59:59';
    private const FIRST_EXPIRED_INSTANT = '2026-12-02 04:00:00';
    private const ENDED_MESSAGE = 'Esta cuenta temporal ya no está vigente.';

    private int $examId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $exam = $this->createExam(['fecha' => self::EXAM_DAY], [$this->aulaId, $this->otraAulaId]);
        $this->examId = (int) $exam->id_examen;
        Carbon::setTestNow('2026-12-01 14:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function assertEnded($response): void
    {
        $response->assertStatus(403)->assertExactJson([
            'message' => self::ENDED_MESSAGE,
            'motivo' => 'cuenta_temporal_vencida',
        ]);
    }

    private function profile(User $user): TemporaryAssistant
    {
        return TemporaryAssistant::findOrFail($user->id_usuario);
    }

    public function test_una_cuenta_vigente_inicia_sesion_con_su_codigo_sin_cambiar_la_contrasena(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);

        $this->loginAs(strtolower($user->cod_sis))
            ->assertOk()
            ->assertJsonPath('data.rol.nombre_rol', 'Auxiliar temporal')
            ->assertJsonPath('data.usuario.debe_cambiar_contrasenia', false);
    }

    public function test_sigue_vigente_hasta_el_ultimo_segundo_del_dia_del_examen_en_la_paz(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow(self::LAST_VALID_INSTANT);

        $this->loginAs($user->cod_sis)->assertOk();
        $this->assertNull($this->profile($user)->fecha_fin);
    }

    public function test_vence_al_pasar_la_ultima_hora_del_dia_y_cierra_la_cuenta(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->assertEnded($this->loginAs($user->cod_sis));

        $profile = $this->profile($user);
        $this->assertSame(TemporaryAssistant::END_EXPIRED, $profile->motivo_fin);
        $this->assertNotNull($profile->fecha_fin);
        $this->assertSame(User::ESTADO_INACTIVO, $user->fresh()->estado);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_un_intento_con_contrasena_incorrecta_no_revela_que_la_cuenta_vencio(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->loginAs($user->cod_sis, 'incorrecta')
            ->assertStatus(401)
            ->assertJsonPath('motivo', 'credenciales_invalidas');
    }

    public function test_una_cuenta_desactivada_por_el_docente_tampoco_ingresa(): void
    {
        $user = $this->createTemporaryAssistant($this->examId, null, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ], 'INACTIVO');

        $this->assertEnded($this->loginAs($user->cod_sis));
        $this->assertSame(TemporaryAssistant::END_DEACTIVATED, $this->profile($user)->motivo_fin);
    }

    public function test_un_token_vigente_se_rechaza_al_vencer_y_se_revocan_todas_las_sesiones(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow('2026-12-02 03:30:00');
        $first = $this->loginAs($user->cod_sis)->json('data.token');
        $second = $this->loginAs($user->cod_sis)->json('data.token');

        $this->withBearer($first)->getJson('/api/auxiliar/examenes')->assertOk();

        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->assertEnded($this->withBearer($first)->getJson('/api/auxiliar/examenes'));
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->withBearer($second)->getJson('/api/auxiliar/examenes')->assertStatus(401);
        $this->assertSame(TemporaryAssistant::END_EXPIRED, $this->profile($user)->motivo_fin);
    }

    public function test_al_cerrarse_por_la_via_de_acceso_deja_una_sola_constancia_firmada_por_la_cuenta(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow('2026-12-02 03:30:00');
        $token = $this->loginAs($user->cod_sis)->json('data.token');
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->withBearer($token)->getJson('/api/auxiliar/examenes');
        $this->loginAs($user->cod_sis);

        $logs = AuditLog::query()
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', 'VENCER_AUXILIAR_TEMPORAL')
            ->get();

        $this->assertCount(1, $logs);
        $this->assertSame($user->id_usuario, $logs->first()->id_usuario);
    }

    public function test_si_el_examen_cambia_de_fecha_el_vencimiento_lo_sigue(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        DB::table('examen')->where('id_examen', $this->examId)->update(['fecha' => '2026-12-05']);
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->loginAs($user->cod_sis)->assertOk();

        Carbon::setTestNow('2026-12-06 04:00:00');

        $this->assertEnded($this->loginAs($user->cod_sis));
    }

    public function test_el_estado_se_deriva_de_la_fecha_aunque_la_tarea_no_haya_corrido(): void
    {
        $lifetime = app(TemporaryAssistantLifetime::class);
        $active = $this->profile($this->createTemporaryAssistant($this->examId));
        $closed = $this->profile($this->createTemporaryAssistant($this->examId, null, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ]));
        $expiredByTask = $this->profile($this->createTemporaryAssistant($this->examId, null, [
            'fecha_fin' => now(),
            'motivo_fin' => TemporaryAssistant::END_EXPIRED,
        ]));

        $this->assertSame('ACTIVO', $lifetime->stateOf($active, self::EXAM_DAY));
        $this->assertSame('DESACTIVADO', $lifetime->stateOf($closed, self::EXAM_DAY));
        $this->assertSame('VENCIDO', $lifetime->stateOf($expiredByTask, self::EXAM_DAY));

        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->assertSame('VENCIDO', $lifetime->stateOf($active, self::EXAM_DAY));
        $this->assertSame('DESACTIVADO', $lifetime->stateOf($closed, self::EXAM_DAY));
    }

    public function test_las_cuentas_que_no_son_temporales_no_se_consultan_ni_se_alteran(): void
    {
        $lifetime = app(TemporaryAssistantLifetime::class);
        $teacher = User::findOrFail($this->docenteId);

        $this->assertNull($lifetime->profileOf($teacher));
        $this->assertFalse($lifetime->hasEnded($teacher));

        Carbon::setTestNow('2030-01-01 00:00:00');

        $lifetime->assertValid($teacher);
        $this->assertSame(User::ESTADO_ACTIVO, $teacher->fresh()->estado);
    }

    public function test_la_tarea_cierra_solo_las_vencidas_y_firma_con_la_cuenta_de_sistema(): void
    {
        $due = $this->createTemporaryAssistant($this->examId);
        $laterExam = (int) $this->createExam(['fecha' => '2026-12-03'], [$this->aulaId])->id_examen;
        $notDue = $this->createTemporaryAssistant($laterExam);
        $alreadyClosed = $this->createTemporaryAssistant($this->examId, null, [
            'fecha_fin' => '2026-12-01 15:00:00+00',
            'motivo_fin' => TemporaryAssistant::END_DEACTIVATED,
        ], 'INACTIVO');
        Carbon::setTestNow('2026-12-02 03:30:00');
        $token = $this->loginAs($due->cod_sis)->json('data.token');
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $closed = app(TemporaryAssistantExpiryService::class)->expireDue();

        $this->assertSame(1, $closed);
        $this->assertSame(TemporaryAssistant::END_EXPIRED, $this->profile($due)->motivo_fin);
        $this->assertSame(User::ESTADO_INACTIVO, $due->fresh()->estado);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->withBearer($token)->getJson('/api/auxiliar/examenes')->assertStatus(401);
        $this->assertNull($this->profile($notDue)->fecha_fin);
        $this->assertSame(TemporaryAssistant::END_DEACTIVATED, $this->profile($alreadyClosed)->motivo_fin);

        $log = AuditLog::query()
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', 'VENCER_AUXILIAR_TEMPORAL')
            ->first();

        $this->assertSame(app(SystemActor::class)->id(), $log->id_usuario);
        $this->assertSame('auxiliar_temporal', $log->tabla_afectada);
    }

    public function test_la_tarea_es_idempotente_y_nunca_reactiva_ni_borra(): void
    {
        $user = $this->createTemporaryAssistant($this->examId);
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);
        $service = app(TemporaryAssistantExpiryService::class);

        $this->assertSame(1, $service->expireDue());
        $this->assertSame(0, $service->expireDue());

        $this->assertSame(1, TemporaryAssistant::where('id_usuario', $user->id_usuario)->count());
        $this->assertSame(User::ESTADO_INACTIVO, $user->fresh()->estado);
        $this->assertSame(1, AuditLog::query()
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', 'VENCER_AUXILIAR_TEMPORAL')
            ->count());
    }

    public function test_la_bitacora_del_cierre_no_guarda_contrasena_ci_ni_telefono(): void
    {
        $user = $this->createTemporaryAssistant($this->examId, null, ['telefono' => '71234567']);
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        app(TemporaryAssistantExpiryService::class)->expireDue();

        $log = AuditLog::query()
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', 'VENCER_AUXILIAR_TEMPORAL')
            ->firstOrFail();
        $stored = json_encode([$log->antiguo_valor, $log->nuevo_valor]);

        $keys = array_keys((array) $log->nuevo_valor);
        sort($keys);

        $this->assertSame(['estado', 'fecha_fin', 'id_examen', 'id_usuario', 'motivo_fin'], $keys);
        $this->assertStringNotContainsString($this->temporaryPassword, $stored);
        $this->assertStringNotContainsString('71234567', $stored);
        $this->assertStringNotContainsString($this->profile($user)->ci_hmac, $stored);
    }

    public function test_la_tarea_esta_programada_cada_minuto_sin_solaparse(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'expire-temporary-assistants');

        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
