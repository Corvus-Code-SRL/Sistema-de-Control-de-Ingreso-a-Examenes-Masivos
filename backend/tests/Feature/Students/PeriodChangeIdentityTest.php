<?php

namespace Tests\Feature\Students;

use App\Models\IdentityLink;
use App\Models\Period;
use App\Services\EntryControl\StudentCiRegistry;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsExamCatalog;
use Tests\Concerns\SeedsIdentityLinks;
use Tests\TestCase;

/**
 * RNF-20 + HU-069: cambiar el período vigente no borra ni deja huérfana la identidad de un estudiante. La huella
 * vigente es la del período en curso; la de otro período se conserva y vuelve a leerse si ese período se reactiva.
 */
class PeriodChangeIdentityTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;
    use SeedsIdentityLinks;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedExamCatalog();
        $this->studentId = $this->createStudentInGroup($this->grupoPropioId, '202210443');
    }

    private function fingerprint(string $ci): string
    {
        return app(CiFingerprint::class)->of(CiNumber::fromString($ci));
    }

    private function makeCurrent(int $periodId): void
    {
        Period::query()->update(['vigente' => false]);
        Period::query()->whereKey($periodId)->update(['vigente' => true]);
    }

    private function insertIdentity(int $periodId, string $ci): void
    {
        $link = $this->createIdentityLink($this->studentId, $this->grupoPropioId, $this->docenteId, IdentityLink::USED);
        DB::table('identidad_estudiante')->insert([
            'id_estudiante' => $this->studentId,
            'id_gestion_periodo' => $periodId,
            'id_enlace' => $link['id'],
            'ci_cifrado' => 'cifrado-de-prueba',
            'ci_hmac' => $this->fingerprint($ci),
            'foto_ruta' => 'identidad/fotos/2026/a.jpg',
            'foto_miniatura_ruta' => 'identidad/fotos/2026/a-min.jpg',
        ]);
    }

    public function test_tras_cambiar_el_periodo_la_identidad_anterior_se_conserva_y_deja_de_leerse(): void
    {
        DB::table('estudiante')->where('id_estudiante', $this->studentId)
            ->update(['ci_hmac' => $this->fingerprint('1111111')]);
        $this->makeCurrent($this->periodoActivoId);
        $this->insertIdentity($this->periodoActivoId, '7894561');
        $registry = app(StudentCiRegistry::class);

        $this->assertSame($this->fingerprint('7894561'), $registry->fingerprintOf($this->studentId));

        $this->makeCurrent($this->periodoAnteriorId);

        $this->assertSame($this->fingerprint('1111111'), $registry->fingerprintOf($this->studentId));
        $this->assertSame(1, DB::table('identidad_estudiante')->where('id_estudiante', $this->studentId)->count());

        $this->makeCurrent($this->periodoActivoId);

        $this->assertSame($this->fingerprint('7894561'), $registry->fingerprintOf($this->studentId));
    }

    public function test_un_estudiante_registrado_en_el_periodo_nuevo_usa_su_identidad_de_ese_periodo(): void
    {
        $this->makeCurrent($this->periodoAnteriorId);
        $this->insertIdentity($this->periodoActivoId, '7894561');
        $registry = app(StudentCiRegistry::class);

        $this->assertNull($registry->fingerprintOf($this->studentId));

        $this->makeCurrent($this->periodoActivoId);

        $this->assertSame($this->fingerprint('7894561'), $registry->fingerprintOf($this->studentId));
    }
}
