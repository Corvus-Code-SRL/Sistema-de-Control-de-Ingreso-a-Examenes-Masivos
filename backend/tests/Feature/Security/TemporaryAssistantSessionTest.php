<?php

namespace Tests\Feature\Security;

use App\Models\Exam;
use App\Models\Session;
use App\Models\User;
use App\Services\Security\SessionRegistry;
use App\Services\Security\TemporaryAssistantExpiryService;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * Registro de sesiones con cuentas de auxiliares temporales (HU-067): cuando la cuenta vence, se desactiva o se
 * regenera su contraseña, cada sesión abierta se cierra como REVOCADA con la hora real del cierre, antes de borrar
 * los tokens. La tarea horaria ya no las encuentra abiertas ni les pone la hora de ingreso como salida.
 *
 * Las horas están en UTC: el vencimiento del 1/12/2026 en La Paz es 2026-12-02 03:59:59 UTC.
 */
class TemporaryAssistantSessionTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private const EXAM_DAY = '2026-12-01';
    private const FIRST_EXPIRED_INSTANT = '2026-12-02 04:00:00';

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->seed(ActionSeeder::class);
        $this->exam = $this->createExam(['fecha' => self::EXAM_DAY], [$this->aulaId, $this->otraAulaId]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: User, 1: string} la cuenta y un token de cada uno de dos dispositivos */
    private function accountWithTwoSessions(string $loginAt): array
    {
        $user = $this->createTemporaryAssistant((int) $this->exam->id_examen);
        Carbon::setTestNow($loginAt);
        $token = (string) $this->loginAs($user->cod_sis)->assertOk()->json('data.token');
        $this->loginAs($user->cod_sis)->assertOk();

        return [$user, $token];
    }

    private function url(string $suffix): string
    {
        return '/api/examenes/' . $this->exam->id_examen . '/auxiliares-temporales' . $suffix;
    }

    private function assertRevokedAt(User $user, string $at): void
    {
        $sessions = Session::where('id_usuario', $user->id_usuario)->orderBy('id_sesion')->get();

        $this->assertCount(2, $sessions);

        foreach ($sessions as $session) {
            $this->assertSame(Session::REVOKED, $session->motivo_salida);
            $this->assertTrue(
                $session->hora_salida->equalTo(Carbon::parse($at)),
                'La salida es ' . $session->hora_salida->toIso8601String() . ' y no ' . $at
            );
            $this->assertTrue($session->hora_salida->greaterThan($session->hora_ingreso));
        }
    }

    /** @return array<int, string> motivo de cada CIERRE_SESION de la cuenta */
    private function closingReasons(User $user): array
    {
        return DB::table('log')
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', 'CIERRE_SESION')
            ->where('log.id_usuario', $user->id_usuario)
            ->orderBy('log.id_log')
            ->pluck('log.nuevo_valor')
            ->map(fn ($value) => json_decode((string) $value, true)['motivo_salida'])
            ->all();
    }

    public function test_desactivar_la_cuenta_revoca_sus_sesiones_con_la_hora_real(): void
    {
        [$user] = $this->accountWithTwoSessions('2026-12-01 12:00:00');
        Carbon::setTestNow('2026-12-01 15:30:00');
        $this->actAsTeacher($this->docenteId);

        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))->assertOk();

        $this->assertRevokedAt($user, '2026-12-01 15:30:00');
        $this->assertSame([Session::REVOKED, Session::REVOKED], $this->closingReasons($user));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $user->id_usuario)->count());
    }

    public function test_regenerar_la_contrasena_revoca_sus_sesiones(): void
    {
        [$user] = $this->accountWithTwoSessions('2026-12-01 12:00:00');
        Carbon::setTestNow('2026-12-01 13:15:00');
        $this->actAsTeacher($this->docenteId);

        $this->postJson($this->url("/{$user->id_usuario}/regenerar-contrasenia"))->assertOk();

        $this->assertRevokedAt($user, '2026-12-01 13:15:00');
    }

    public function test_al_vencer_por_la_tarea_revoca_las_sesiones_con_la_hora_de_la_tarea(): void
    {
        [$user] = $this->accountWithTwoSessions('2026-12-02 03:30:00');
        Carbon::setTestNow('2026-12-02 04:05:00');

        $this->assertSame(1, app(TemporaryAssistantExpiryService::class)->expireDue());

        $this->assertRevokedAt($user, '2026-12-02 04:05:00');
    }

    public function test_al_vencer_mientras_usa_el_token_revoca_todas_sus_sesiones(): void
    {
        [$user, $token] = $this->accountWithTwoSessions('2026-12-02 03:30:00');
        Carbon::setTestNow(self::FIRST_EXPIRED_INSTANT);

        $this->withBearer($token)->getJson('/api/auxiliar/examenes')->assertStatus(403);

        $this->assertRevokedAt($user, self::FIRST_EXPIRED_INSTANT);
    }

    public function test_la_tarea_horaria_ya_no_encuentra_abiertas_las_sesiones_revocadas(): void
    {
        [$user] = $this->accountWithTwoSessions('2026-12-01 12:00:00');
        Carbon::setTestNow('2026-12-01 15:30:00');
        $this->actAsTeacher($this->docenteId);
        $this->postJson($this->url("/{$user->id_usuario}/desactivar"))->assertOk();

        Carbon::setTestNow('2026-12-02 06:00:00');

        $this->assertSame(0, app(SessionRegistry::class)->closeExpired());
        $this->assertRevokedAt($user, '2026-12-01 15:30:00');
    }
}
