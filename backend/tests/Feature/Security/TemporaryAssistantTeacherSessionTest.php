<?php

namespace Tests\Feature\Security;

use App\Models\Exam;
use App\Models\Session;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ActionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SeedsTemporaryAssistants;
use Tests\TestCase;

/**
 * RNF-07 con HU-067: el docente actúa con su token real (no Sanctum::actingAs) sobre un auxiliar temporal que tiene
 * una sesión abierta. El cierre de esa sesión lo firma el auxiliar y la petición es del docente: la bitácora no
 * debe unir la fila del auxiliar a la sesión del docente, porque la clave foránea (id_sesion, id_usuario) de `log`
 * lo rechazaría y la acción terminaría en error 500.
 */
class TemporaryAssistantTeacherSessionTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsTemporaryAssistants;

    private const EXAM_DAY = '2026-12-01';

    private const LOGIN_AT = '2026-12-01 12:00:00';

    private const TEACHER_LOGIN_AT = '2026-12-01 12:05:00';

    private const ACTION_AT = '2026-12-01 15:30:00';

    private Exam $exam;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTemporaryAssistants();
        $this->seed(ActionSeeder::class);
        $this->exam = $this->createExam(['fecha' => self::EXAM_DAY], [$this->aulaId, $this->otraAulaId]);

        $this->teacher = User::findOrFail($this->docenteId);
        $this->teacher->forceFill([
            'contrasenia' => Hash::make($this->temporaryPassword),
            'debe_cambiar_contrasenia' => false,
        ])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * El auxiliar con una sesión abierta y el token real del docente.
     *
     * @return array{0: User, 1: string}
     */
    private function assistantAndTeacherToken(): array
    {
        $assistant = $this->createTemporaryAssistant((int) $this->exam->id_examen);

        Carbon::setTestNow(self::LOGIN_AT);
        $this->loginAs($assistant->cod_sis)->assertOk();

        Carbon::setTestNow(self::TEACHER_LOGIN_AT);
        $teacherToken = $this->loginAs($this->teacher->cod_sis)->assertOk()->sessionToken();

        Carbon::setTestNow(self::ACTION_AT);

        return [$assistant, $teacherToken];
    }

    private function url(string $suffix): string
    {
        return '/api/examenes/' . $this->exam->id_examen . '/auxiliares-temporales' . $suffix;
    }

    private function assertAssistantSessionRevoked(User $assistant): void
    {
        $session = Session::where('id_usuario', $assistant->id_usuario)->firstOrFail();

        $this->assertSame(Session::REVOKED, $session->motivo_salida);
        $this->assertTrue(
            $session->hora_salida->equalTo(Carbon::parse(self::ACTION_AT)),
            'La salida es ' . $session->hora_salida->toIso8601String() . ' y no ' . self::ACTION_AT
        );
    }

    /** Sesión de la fila de bitácora de la operación firmada por la cuenta; null si quedó sin sesión. */
    private function sessionOfLog(string $operation, User $signer): ?int
    {
        $value = DB::table('log')
            ->join('accion', 'accion.id_accion', '=', 'log.id_accion')
            ->where('accion.operacion', $operation)
            ->where('log.id_usuario', $signer->id_usuario)
            ->orderByDesc('log.id_log')
            ->value('log.id_sesion');

        return $value === null ? null : (int) $value;
    }

    private function teacherSessionId(): int
    {
        return (int) Session::where('id_usuario', $this->teacher->id_usuario)->value('id_sesion');
    }

    public function test_desactivar_con_el_token_real_del_docente_revoca_la_sesion_del_auxiliar(): void
    {
        [$assistant, $teacherToken] = $this->assistantAndTeacherToken();

        $this->withBearer($teacherToken)->postJson($this->url("/{$assistant->id_usuario}/desactivar"))->assertOk();

        $this->assertAssistantSessionRevoked($assistant);
        $this->assertSame(
            $this->teacherSessionId(),
            $this->sessionOfLog('DESACTIVAR_AUXILIAR_TEMPORAL', $this->teacher)
        );
        $this->assertNull($this->sessionOfLog('CIERRE_SESION', $assistant));
        $this->assertSame(
            0,
            DB::table('personal_access_tokens')->where('tokenable_id', $assistant->id_usuario)->count()
        );
    }

    public function test_regenerar_la_contrasenia_con_el_token_real_del_docente_revoca_la_sesion_del_auxiliar(): void
    {
        [$assistant, $teacherToken] = $this->assistantAndTeacherToken();

        $this->withBearer($teacherToken)
            ->postJson($this->url("/{$assistant->id_usuario}/regenerar-contrasenia"))
            ->assertOk();

        $this->assertAssistantSessionRevoked($assistant);
        $this->assertSame(
            $this->teacherSessionId(),
            $this->sessionOfLog('REGENERAR_CLAVE_AUXILIAR_TEMPORAL', $this->teacher)
        );
        $this->assertNull($this->sessionOfLog('CIERRE_SESION', $assistant));
    }
}
