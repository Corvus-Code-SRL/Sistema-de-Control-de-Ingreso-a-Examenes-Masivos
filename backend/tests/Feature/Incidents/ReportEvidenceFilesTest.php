<?php

namespace Tests\Feature\Incidents;

use App\Models\Exam;
use App\Models\IncidentType;
use App\Models\Student;
use App\Models\StudentReport;
use App\Models\User;
use App\Support\Storage\IncidentEvidenceStorage;
use App\Support\FaultTypeContext;
use Database\Seeders\IncidentTypeSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\SeedsExamCatalog;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\MakesTestPhotos;
use Tests\TestCase;

/** Hasta tres archivos de evidencia (JPG, PNG o PDF, 9 MB cada uno) por reporte. */
class ReportEvidenceFilesTest extends TestCase
{
    use DatabaseTransactions;
    use MakesTestPhotos;
    use SeedsExamCatalog;
    use SeedsRiskCenterRecords;

    private const FORMAT = 'Formato no permitido. Use JPG, PNG o PDF.';
    private const SIZE = 'El archivo supera 9 MB.';
    private const COUNT = 'Puede adjuntar hasta 3 archivos.';

    private Exam $exam;
    private array $context;
    private int $attemptId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExamCatalog();
        $this->seed(IncidentTypeSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        $this->exam = $this->createExam(
            $this->examStateAttributes('INGRESO_ABIERTO'),
            [$this->aulaId, $this->otraAulaId]
        );
        $this->context = [
            'id_usuario' => $this->docenteId,
            'id_examen' => $this->exam->id_examen,
            'id_ambiente' => $this->aulaId,
            'id_estudiante' => Student::query()->firstOrFail()->id_estudiante,
            'id_tipo_falta' => IncidentType::query()->availableIn(FaultTypeContext::ENTRY)
                ->orderBy('id_falta')->firstOrFail()->id_falta,
        ];
        $this->attemptId = $this->insertEntryAttempt($this->context);
        $this->actingAs(User::query()->findOrFail($this->docenteId));
    }

    private function send(array $files)
    {
        return $this->post(
            "/api/control-ingreso/examenes/{$this->exam->id_examen}/intentos/{$this->attemptId}/reporte",
            array_merge([
                'id_tipo_falta' => $this->context['id_tipo_falta'],
                'descripcion' => 'La fotografía no corresponde al estudiante.',
            ], $files),
            ['Accept' => 'application/json']
        );
    }

    private function photos(int $count): array
    {
        $files = [];

        for ($i = 1; $i <= $count; $i++) {
            $files[] = UploadedFile::fake()->image("foto{$i}.jpg");
        }

        return $files;
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, StudentReport::query()->count());
        $this->assertSame(0, DB::table('evidencia_reporte')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string, array{0: int}> */
    public function allowedCounts(): array
    {
        return ['ninguna' => [0], 'una' => [1], 'dos' => [2], 'tres' => [3]];
    }

    /** @dataProvider allowedCounts */
    public function testAcceptsFromZeroToThreePhotosAndKeepsTheirOrder(int $count): void
    {
        $id = $this->send($count === 0 ? [] : ['evidencias' => $this->photos($count)])
            ->assertCreated()->json('data.id_reporte_est');

        $rows = DB::table('evidencia_reporte')->where('id_reporte_est', $id)->orderBy('orden')->get();
        $this->assertSame($count === 0 ? [] : range(1, $count), $rows->pluck('orden')->all());
        $this->assertCount($count, Storage::disk('local')->allFiles('evidencias/reportes'));

        foreach ($rows as $row) {
            Storage::disk('local')->assertExists($row->ruta);
        }

        $report = StudentReport::query()->findOrFail($id);
        $this->assertSame($rows->first()->ruta ?? null, $report->evidencia_public_id);
        $this->assertSame($report->evidencia_public_id, $report->evidencia_url);
    }

    public function testAcceptsAMixOfJpgPngAndPdf(): void
    {
        $this->send(['evidencias' => [
            UploadedFile::fake()->image('rostro.jpg'),
            UploadedFile::fake()->image('material.png'),
            UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf'),
        ]])->assertCreated();

        $this->assertSame(3, DB::table('evidencia_reporte')->count());
    }

    public function testRejectsAFourthFile(): void
    {
        $this->send(['evidencias' => $this->photos(4)])
            ->assertStatus(422)->assertJsonPath('errors.evidencias.0', self::COUNT);

        $this->assertNothingStored();
    }

    public function testTheOldSingleFieldCountsTowardsTheSameLimit(): void
    {
        $this->send(['evidencia' => UploadedFile::fake()->image('a.jpg'), 'evidencias' => $this->photos(3)])
            ->assertStatus(422)->assertJsonPath('errors.evidencias.0', self::COUNT);

        $this->assertNothingStored();
    }

    public function testAcceptsThreeFilesOfExactlyNineMegabytes(): void
    {
        $this->send(['evidencias' => [
            UploadedFile::fake()->image('a.jpg')->size(9216),
            UploadedFile::fake()->image('b.png')->size(9216),
            UploadedFile::fake()->create('c.pdf', 9216, 'application/pdf'),
        ]])->assertCreated();
    }

    public function testRejectsAFileOfMoreThanNineMegabytes(): void
    {
        $heavy = UploadedFile::fake()->image('pesada.jpg')->size(9319);

        $this->send(['evidencias' => [UploadedFile::fake()->image('a.jpg'), $heavy]])
            ->assertStatus(422)->assertJsonValidationErrors('evidencias.1')
            ->assertSee(self::SIZE, false);
        $this->send(['evidencia' => $heavy])
            ->assertStatus(422)->assertJsonPath('errors.evidencia.0', self::SIZE);

        $this->assertNothingStored();
    }

    public function testRejectsATextFileRenamedAsJpg(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'falsa');
        file_put_contents($path, 'esto no es una imagen');
        $fake = new UploadedFile($path, 'falsa.jpg', 'image/jpeg', null, true);

        $response = $this->send(['evidencias' => [$fake]])->assertStatus(422);

        $this->assertSame(self::FORMAT, $response->json('errors')['evidencias.0'][0]);
        $this->assertNothingStored();
        @unlink($path);
    }

    public function testAFailureOnTheThirdFileLeavesNoReportAndNoFiles(): void
    {
        $this->app->instance(IncidentEvidenceStorage::class, new class extends IncidentEvidenceStorage {
            private int $calls = 0;

            public function store(UploadedFile $file): string
            {
                if (++$this->calls === 3) {
                    throw new RuntimeException('Fallo simulado del disco');
                }

                return parent::store($file);
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->send(['evidencias' => $this->photos(3)]);
            $this->fail('El tercer archivo debía fallar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado del disco', $exception->getMessage());
        }

        $this->assertNothingStored();
    }

    public function testTheAuditLogKeepsTheCountAndNoPaths(): void
    {
        $this->send(['evidencias' => $this->photos(3)])->assertCreated();

        $logged = DB::table('log')->where('tabla_afectada', 'reporte_estudiante')->value('nuevo_valor');

        $this->assertSame(3, json_decode($logged, true)['cantidad_fotos']);
        $this->assertStringNotContainsString('evidencia', $logged);
    }

    /** @return array<string, array{0: string}> */
    public function reportRoutes(): array
    {
        return [
            'control de ingreso' => ['/api/control-ingreso/examenes/1/intentos/2/reporte'],
            'ingreso con retraso' => ['/api/control-ingreso/examenes/1/retrasos/intentos/2/reporte'],
            'durante el examen' => ['/api/examenes/1/estudiantes/2/incidencias'],
        ];
    }

    /** @dataProvider reportRoutes */
    public function testABodyOverPostMaxSizeAnswers413InSpanish(string $url): void
    {
        $response = $this->app->make(ExceptionHandler::class)
            ->render(Request::create($url, 'POST'), new PostTooLargeException());

        $this->assertSame(413, $response->getStatusCode());
        $this->assertSame(
            'Los archivos pesan demasiado. Adjunte hasta 3 de 9 MB cada uno.',
            json_decode($response->getContent(), true)['message']
        );
    }

    public function testStoresThePhotosCompressedAndServesThemWithTheRightContentType(): void
    {
        $id = $this->send(['evidencias' => [
            $this->photoUpload($this->withOrientation($this->jpegBytes(3000, 2000), 6), 'rostro.jpg'),
            $this->photoUpload($this->pngBytes(2400, 1600), 'captura.png'),
            $this->photoUpload($this->pngBytes(2400, 1600, true), 'recorte.png'),
        ]])->assertCreated()->json('data.id_reporte_est');

        $paths = DB::table('evidencia_reporte')->where('id_reporte_est', $id)->orderBy('orden')->pluck('ruta');
        $disk = Storage::disk('local');

        $this->assertSame(['jpg', 'jpg', 'png'], $paths->map(fn ($path) => pathinfo($path, PATHINFO_EXTENSION))->all());
        $this->assertSame([1365, 2048], array_slice(getimagesize($disk->path($paths[0])), 0, 2));
        $this->assertSame([2048, 1365], array_slice(getimagesize($disk->path($paths[1])), 0, 2));
        $this->assertSame($paths[0], StudentReport::query()->findOrFail($id)->evidencia_public_id);

        foreach (['image/jpeg', 'image/jpeg', 'image/png'] as $index => $type) {
            $this->get("/api/docente/incidencias/estudiante-{$id}/evidencia?orden=" . ($index + 1))
                ->assertOk()->assertHeader('Content-Type', $type);
        }
    }
}
