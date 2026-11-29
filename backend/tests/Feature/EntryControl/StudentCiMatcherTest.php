<?php

namespace Tests\Feature\EntryControl;

use App\Models\User;
use App\Services\EntryControl\CiComparisonLimiter;
use App\Services\EntryControl\StudentCiMatcher;
use App\Support\Identity\CiFingerprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/** RNF-08: el CI solo se compara en el servidor, con límite por cuenta y examen, y nunca se registra. */
class StudentCiMatcherTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    private const EXAM = 7001;

    private User $actor;
    private User $other;
    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();

        $this->actor = User::query()->findOrFail($this->docenteId);
        $this->other = User::query()->findOrFail($this->otroDocenteId);
        $this->studentId = (int) DB::table('estudiante')->insertGetId([
            'cod_sis' => '202600555',
            'ci_hmac' => $this->ciHash('7894561-1B'),
            'nombre' => 'Ana',
            'apellido_paterno' => 'Rojas',
            'estado' => 'ACTIVO',
        ], 'id_estudiante');
        config(['sciem.rate_limits.ci_comparacion' => 3]);
        $this->clearCounters();
    }

    protected function tearDown(): void
    {
        $this->clearCounters();
        parent::tearDown();
    }

    private function clearCounters(): void
    {
        foreach ([self::EXAM, self::EXAM + 1] as $exam) {
            foreach ([$this->actor, $this->other] as $user) {
                RateLimiter::clear('ci-comparacion:' . $exam . ':' . $user->getKey());
            }
        }
    }

    private function matcher(): StudentCiMatcher
    {
        return $this->app->make(StudentCiMatcher::class);
    }

    public function test_coincide_con_cualquier_escritura_equivalente_del_ci(): void
    {
        foreach (['7894561-1B', '7894561-1b', ' 7894561 - 1B '] as $typed) {
            $this->assertSame(
                CiFingerprint::COINCIDE,
                $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, $typed)
            );
        }
    }

    public function test_distingue_no_coincide_no_registrado_y_no_presentado(): void
    {
        $withoutCi = (int) DB::table('estudiante')->insertGetId([
            'cod_sis' => '202600556', 'nombre' => 'Luis', 'apellido_paterno' => 'Vega', 'estado' => 'ACTIVO',
        ], 'id_estudiante');

        $this->assertSame(
            CiFingerprint::NO_COINCIDE,
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '7894561')
        );
        $this->assertSame(
            CiFingerprint::NO_COINCIDE,
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, 'no es un ci')
        );
        $this->assertSame(
            CiFingerprint::NO_REGISTRADO,
            $this->matcher()->check(self::EXAM, $this->actor, $withoutCi, '7894561')
        );
        $this->assertSame(
            StudentCiMatcher::NOT_PRESENTED,
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, null)
        );
        $this->assertSame(
            StudentCiMatcher::NOT_PRESENTED,
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '  ')
        );
    }

    public function test_solo_se_registra_el_no_coincide_y_nunca_el_ci_ni_la_huella(): void
    {
        $logged = [];
        Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) use (&$logged): void {
            $logged[] = [$message, $context];
        });
        Log::shouldReceive('warning')->never();

        $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '7894561-1B');
        $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '5550001');

        $this->assertCount(1, $logged);
        $this->assertSame('ci.no_coincide', $logged[0][0]);
        $this->assertSame([
            'id_examen' => self::EXAM,
            'id_usuario' => $this->actor->getKey(),
            'id_estudiante' => $this->studentId,
            'resultado' => CiFingerprint::NO_COINCIDE,
        ], $logged[0][1]);

        $dump = json_encode($logged);
        $this->assertStringNotContainsString('5550001', $dump);
        $this->assertStringNotContainsString($this->ciHash('7894561-1B'), $dump);
    }

    public function test_annotate_deja_el_resultado_en_el_registro_sin_el_ci(): void
    {
        $record = ['estudiante' => ['id_estudiante' => $this->studentId, 'cod_sis' => '202600555']];

        $annotated = $this->matcher()->annotate(self::EXAM, $this->actor, $record, '7894561-1B');

        $this->assertSame(CiFingerprint::COINCIDE, $annotated['estudiante']['ci_estado']);
        $this->assertArrayNotHasKey('ci', $annotated['estudiante']);
    }

    public function test_matched_flag_traduce_el_estado_para_el_intento(): void
    {
        $this->assertTrue(StudentCiMatcher::matchedFlag(CiFingerprint::COINCIDE));
        $this->assertFalse(StudentCiMatcher::matchedFlag(CiFingerprint::NO_COINCIDE));
        $this->assertNull(StudentCiMatcher::matchedFlag(CiFingerprint::NO_REGISTRADO));
        $this->assertNull(StudentCiMatcher::matchedFlag(StudentCiMatcher::NOT_PRESENTED));
        $this->assertNull(StudentCiMatcher::matchedFlag(null));
    }

    public function test_el_tope_es_por_cuenta_y_examen_y_no_bloquea_al_estudiante(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '5550001');
        }

        try {
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '7894561-1B');
            $this->fail('La cuarta comparación de la misma cuenta debía frenarse.');
        } catch (ThrottleRequestsException $exception) {
            $this->assertArrayHasKey('Retry-After', $exception->getHeaders());
        }

        $this->assertSame(
            CiFingerprint::COINCIDE,
            $this->matcher()->check(self::EXAM, $this->other, $this->studentId, '7894561-1B'),
            'Otra cuenta no queda afectada por los intentos fallidos de la primera.'
        );
        $this->assertSame(
            CiFingerprint::COINCIDE,
            $this->matcher()->check(self::EXAM + 1, $this->actor, $this->studentId, '7894561-1B'),
            'Otro examen tiene su propio contador.'
        );
    }

    public function test_sin_ci_escrito_no_gasta_el_tope(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, null);
        }

        $this->assertSame(
            CiFingerprint::COINCIDE,
            $this->matcher()->check(self::EXAM, $this->actor, $this->studentId, '7894561-1B')
        );
    }

    public function test_el_limitador_registra_el_exceso_sin_datos_personales(): void
    {
        $limiter = $this->app->make(CiComparisonLimiter::class);
        for ($i = 0; $i < 3; $i++) {
            $limiter->hit($this->actor, self::EXAM);
        }

        Log::shouldReceive('warning')->once()->with('ci.comparaciones_excedidas', [
            'id_examen' => self::EXAM,
            'id_usuario' => $this->actor->getKey(),
        ]);

        $this->expectException(ThrottleRequestsException::class);
        $limiter->hit($this->actor, self::EXAM);
    }
}
