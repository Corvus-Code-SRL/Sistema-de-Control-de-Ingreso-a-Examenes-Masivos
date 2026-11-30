<?php

namespace Tests\Feature\Students;

use App\Models\IdentityLink;
use App\Services\Academic\IdentityRegistrationService;
use App\Services\EntryControl\EntryControlSnapshotService;
use App\Services\EntryControl\RoomAssignmentService;
use App\Services\EntryControl\StudentCiRegistry;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use App\Support\Storage\IdentityPhotoStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\SeedsExamCatalog;
use Tests\Concerns\SeedsIdentityLinks;
use Tests\TestCase;

/**
 * HU-069 + RNF-08: la huella del CI que ve el control de ingreso sale primero de identidad_estudiante del período
 * vigente y, si no hay, de estudiante.ci_hmac; y registrar la identidad actualiza el snapshot de los exámenes
 * abiertos del estudiante sin esperar a reabrir el control.
 */
class IdentityRegistrationCiRegistryTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;
    use SeedsIdentityLinks;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(IdentityPhotoStorage::DISK);
        $this->seedExamCatalog();
        $this->studentId = $this->createStudentInGroup($this->grupoPropioId, '202210443');
    }

    private function fingerprint(string $ci): string
    {
        return app(CiFingerprint::class)->of(CiNumber::fromString($ci));
    }

    private function registry(): StudentCiRegistry
    {
        return app(StudentCiRegistry::class);
    }

    private function previousPeriodId(): int
    {
        return (int) DB::table('grupo')->where('id_grupo', $this->grupoPeriodoAnteriorId)->value('id_gestion_periodo');
    }

    private function legacyFingerprint(int $studentId, string $ci): void
    {
        DB::table('estudiante')->where('id_estudiante', $studentId)->update(['ci_hmac' => $this->fingerprint($ci)]);
    }

    private function insertIdentity(int $studentId, int $periodId, string $ci): void
    {
        $link = $this->createIdentityLink($studentId, $this->grupoPropioId, $this->docenteId, IdentityLink::USED);
        DB::table('identidad_estudiante')->insert([
            'id_estudiante' => $studentId,
            'id_gestion_periodo' => $periodId,
            'id_enlace' => $link['id'],
            'ci_cifrado' => 'cifrado-de-prueba',
            'ci_hmac' => $this->fingerprint($ci),
            'foto_ruta' => 'identidad/fotos/2026/a.jpg',
            'foto_miniatura_ruta' => 'identidad/fotos/2026/a-min.jpg',
        ]);
    }

    private function openSnapshot(): int
    {
        $exam = $this->createExam([], [$this->aulaId]);
        DB::table('grupo_examen')->insert(['id_examen' => $exam->id_examen, 'id_grupo' => $this->grupoPropioId]);
        $this->putExamInState((int) $exam->id_examen, 'INGRESO_ABIERTO');
        app(RoomAssignmentService::class)->prepare($exam->id_examen);

        return (int) $exam->id_examen;
    }

    private function register(string $state = IdentityLink::SENT, string $ci = '7894561-1B'): string
    {
        $link = $this->createIdentityLink($this->studentId, $this->grupoPropioId, $this->docenteId, $state);
        $photo = UploadedFile::fake()->image('foto.jpg', 600, 800);

        return app(IdentityRegistrationService::class)
            ->register($link['token'], CiNumber::fromString($ci), (string) $photo->getRealPath());
    }

    public function test_sin_ci_registrado_no_hay_huella(): void
    {
        $this->assertNull($this->registry()->fingerprintOf($this->studentId));
        $this->assertSame([], $this->registry()->fingerprintsOf([$this->studentId]));
        $this->assertSame([], $this->registry()->fingerprintsOf([]));
    }

    public function test_sin_identidad_del_periodo_usa_la_huella_de_estudiante(): void
    {
        $this->legacyFingerprint($this->studentId, '1111111');

        $this->assertSame($this->fingerprint('1111111'), $this->registry()->fingerprintOf($this->studentId));
    }

    public function test_la_identidad_del_periodo_vigente_tiene_prioridad_sobre_estudiante(): void
    {
        $this->legacyFingerprint($this->studentId, '1111111');
        $this->insertIdentity($this->studentId, $this->periodoActivoId, '2222222');

        $this->assertSame($this->fingerprint('2222222'), $this->registry()->fingerprintOf($this->studentId));
        $this->assertSame(
            [$this->studentId => $this->fingerprint('2222222')],
            $this->registry()->fingerprintsOf([$this->studentId])
        );
    }

    public function test_una_identidad_de_otro_periodo_no_cuenta(): void
    {
        $this->insertIdentity($this->studentId, $this->previousPeriodId(), '2222222');

        $this->assertNull($this->registry()->fingerprintOf($this->studentId));

        $this->legacyFingerprint($this->studentId, '1111111');
        $this->assertSame($this->fingerprint('1111111'), $this->registry()->fingerprintOf($this->studentId));
    }

    public function test_la_busqueda_por_huella_une_ambos_origenes_sin_usar_huellas_reemplazadas(): void
    {
        $byIdentity = $this->createStudentInGroup($this->grupoPropioId, '202210444');
        $byStudent = $this->createStudentInGroup($this->grupoPropioId, '202210445');
        $replaced = $this->createStudentInGroup($this->grupoPropioId, '202210446');

        $this->insertIdentity($byIdentity, $this->periodoActivoId, '3333333');
        $this->legacyFingerprint($byStudent, '3333333');
        $this->legacyFingerprint($replaced, '3333333');
        $this->insertIdentity($replaced, $this->periodoActivoId, '4444444');

        $this->assertSame(
            [$byIdentity, $byStudent],
            $this->registry()->studentIdsByFingerprint($this->fingerprint('3333333'))
        );
        $this->assertSame([$replaced], $this->registry()->studentIdsByFingerprint($this->fingerprint('4444444')));
    }

    public function test_el_snapshot_refleja_en_ci_pendiente_la_identidad_ya_registrada(): void
    {
        $this->insertIdentity($this->studentId, $this->periodoActivoId, '7894561-1B');
        $examId = $this->openSnapshot();

        $record = app(EntryControlSnapshotService::class)->studentById($examId, $this->studentId);

        $this->assertFalse($record['estudiante']['ci_pendiente']);
        $this->assertStringNotContainsString($this->fingerprint('7894561-1B'), (string) json_encode($record));
    }

    public function test_registrar_la_identidad_actualiza_el_snapshot_abierto_sin_esperar(): void
    {
        $examId = $this->openSnapshot();
        $snapshots = app(EntryControlSnapshotService::class);
        $this->assertTrue($snapshots->studentById($examId, $this->studentId)['estudiante']['ci_pendiente']);

        $this->assertSame(IdentityRegistrationService::REGISTERED, $this->register());

        $record = $snapshots->studentById($examId, $this->studentId);
        $this->assertFalse($record['estudiante']['ci_pendiente']);
        $this->assertStringNotContainsString('7894561', (string) json_encode($record));
    }

    public function test_un_fallo_de_redis_no_deshace_el_registro_confirmado(): void
    {
        $this->mock(EntryControlSnapshotService::class, function ($mock) {
            $mock->shouldReceive('refreshIdentity')->once()->with($this->studentId)
                ->andThrow(new RuntimeException('Redis caído'));
        });
        Log::spy();

        $this->assertSame(IdentityRegistrationService::REGISTERED, $this->register());

        $this->assertSame(1, DB::table('identidad_estudiante')->where('id_estudiante', $this->studentId)->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_sin_snapshot_activo_no_actualiza_nada(): void
    {
        $this->assertSame(0, app(EntryControlSnapshotService::class)->refreshIdentity($this->studentId));
    }

    public function test_un_enlace_ya_usado_no_toca_el_snapshot(): void
    {
        $this->mock(EntryControlSnapshotService::class, function ($mock) {
            $mock->shouldReceive('refreshIdentity')->never();
        });

        $this->assertSame(IdentityRegistrationService::ALREADY_DONE, $this->register(IdentityLink::USED));
    }
}
