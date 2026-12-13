<?php

namespace Tests\Feature\Incidents;

use App\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SeedsRectifications;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/** La revisión del docente, la Central de Riesgo y la rectificación muestran todos los archivos, en orden. */
class ReportEvidenceViewsTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsRectifications;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private const NAMES = ['rostro.jpg', 'material.png', 'acta.pdf'];

    private array $context;

    private int $reportId;

    private int $recordId;

    private string $teacherId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->seedSecurityAccounts();
        $this->context = $this->createReportingContext();
        $record = $this->insertApprovedRecord($this->context, [
            'evidencia_url' => 'evidencias/reportes/rostro.jpg',
            'evidencia_public_id' => 'evidencias/reportes/rostro.jpg',
        ]);
        $this->reportId = $record['id_reporte_est'];
        $this->recordId = $record['id_cr_estudiante'];

        foreach (self::NAMES as $index => $name) {
            Storage::disk('local')->put("evidencias/reportes/{$name}", "contenido de {$name}");
            DB::table('evidencia_reporte')->insert([
                'id_reporte_est' => $this->reportId,
                'ruta' => "evidencias/reportes/{$name}",
                'orden' => $index + 1,
            ]);
        }

        $this->teacherId = $this->makeApproverActive($this->recordId);
    }

    private function assertDownloads(string $url): void
    {
        foreach (self::NAMES as $index => $name) {
            $response = $this->get($url . '?orden=' . ($index + 1))->assertOk();
            $this->assertSame("contenido de {$name}", $response->streamedContent());
        }

        $this->assertSame('contenido de rostro.jpg', $this->get($url)->assertOk()->streamedContent());
        $this->getJson($url . '?orden=4')->assertNotFound();
        $this->getJson($url . '?orden=abc')->assertNotFound();
    }

    public function testTheTeacherReviewListsAndServesEveryFile(): void
    {
        $this->actAsUserId($this->teacherId);
        $base = "/api/docente/incidencias/estudiante-{$this->reportId}";
        $path = "/docente/incidencias/estudiante-{$this->reportId}/evidencia";

        $data = $this->getJson($base)->assertOk()->json('data');

        $this->assertSame(self::NAMES, array_column($data['evidencias'], 'nombre'));
        $this->assertSame(
            [$path, "{$path}?orden=2", "{$path}?orden=3"],
            array_column($data['evidencias'], 'url')
        );
        $this->assertSame('rostro.jpg', $data['evidencia']['nombre']);
        $this->assertSame($path, $data['evidencia_url']);
        $this->assertDownloads("{$base}/evidencia");
    }

    public function testTheRiskCenterListsAndServesEveryFile(): void
    {
        $this->actAs($this->createAccount(Role::ADMINISTRADOR));
        $base = "/api/central-riesgo/{$this->recordId}";

        $data = $this->getJson($base)->assertOk()->json('data');

        $this->assertSame(self::NAMES, array_column($data['evidencias'], 'nombre_archivo'));
        $this->assertSame('rostro.jpg', $data['evidencia']['nombre_archivo']);
        $this->assertDownloads("{$base}/evidencia");
    }

    public function testTheRectificationViewOfTheAdministratorListsEveryFile(): void
    {
        $this->actAs($this->createAccount(Role::ADMINISTRADOR));

        $data = $this->getJson("/api/rectificacion-riesgo/registros/{$this->recordId}")->assertOk()->json('data');

        $this->assertSame(self::NAMES, array_column($data['evidencias'], 'nombre_archivo'));
        $this->assertSame('rostro.jpg', $data['evidencia']['nombre_archivo']);
    }

    public function testTheRectificationRequestOfTheTeacherListsAndServesEveryFile(): void
    {
        $requestId = $this->insertRectificationRequest($this->recordId);
        $this->actAsUserId($this->teacherId);

        $card = $this->getJson('/api/solicitudes-rectificacion')->assertOk()->json('data.0');

        $this->assertSame(self::NAMES, array_column($card['evidencias'], 'nombre_archivo'));
        $this->assertSame('rostro.jpg', $card['evidencia']['nombre_archivo']);
        $this->assertDownloads("/api/solicitudes-rectificacion/{$requestId}/evidencia-reporte");
    }

    public function testAReportWithOnlyTheOldColumnShowsOneFile(): void
    {
        DB::table('evidencia_reporte')->where('id_reporte_est', $this->reportId)->delete();
        $this->actAs($this->createAccount(Role::ADMINISTRADOR));

        $data = $this->getJson("/api/central-riesgo/{$this->recordId}")->assertOk()->json('data');

        $this->assertSame(['rostro.jpg'], array_column($data['evidencias'], 'nombre_archivo'));
    }
}
