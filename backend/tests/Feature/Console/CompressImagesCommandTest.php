<?php

namespace Tests\Feature\Console;

use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\MakesTestPhotos;
use Tests\Concerns\SeedsRectifications;
use Tests\Concerns\SeedsRiskCenterRecords;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/** sciem:comprimir-imagenes sobre fotos ya guardadas y las rutas que la base tiene de ellas. */
class CompressImagesCommandTest extends TestCase
{
    use DatabaseTransactions;
    use MakesTestPhotos;
    use SeedsRectifications;
    use SeedsRiskCenterRecords;
    use SeedsSecurityAccounts;

    private const FIRST = 'evidencias/reportes/primera.png';
    private const SECOND = 'evidencias/reportes/segunda.jpg';
    private const PDF = 'evidencias/reportes/acta.pdf';
    private const REJECTION = 'evidencias/rectificaciones/rechazo.jpg';

    private int $reportId;

    private int $requestId;

    /** @var array<string, string> */
    private array $originals;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->seedSecurityAccounts();
        $record = $this->insertApprovedRecord($this->createReportingContext());
        $recordId = $record['id_cr_estudiante'];
        $this->reportId = $record['id_reporte_est'];
        $this->requestId = $this->insertRectificationRequest($recordId, [
            'motivo_solicitud' => 'El reporte correspondía a otra persona de la fila.',
        ]);

        $this->originals = [
            self::FIRST => $this->pngBytes(2400, 1600),
            self::SECOND => $this->withOrientation($this->jpegBytes(3000, 2000), 6),
            self::PDF => "%PDF-1.4\n%%EOF",
            self::REJECTION => $this->jpegBytes(2600, 1800),
        ];

        foreach ($this->originals as $path => $bytes) {
            Storage::disk('local')->put($path, $bytes);
        }

        DB::table('reporte_estudiante')->where('id_reporte_est', $this->reportId)
            ->update(['evidencia_public_id' => self::FIRST, 'evidencia_url' => self::FIRST]);
        DB::table('evidencia_reporte')->where('id_reporte_est', $this->reportId)->delete();

        foreach ([self::FIRST, self::SECOND, self::PDF] as $index => $path) {
            DB::table('evidencia_reporte')
                ->insert(['id_reporte_est' => $this->reportId, 'ruta' => $path, 'orden' => $index + 1]);
        }

        DB::table('solicitud_rectificacion')->where('id_solicitud_rect', $this->requestId)->update([
            'estado' => 'RECHAZADA',
            'fecha_respuesta' => now(),
            'motivo_rechazo' => 'El reporte sí tenía sustento.',
            'evidencia_public_id' => self::REJECTION,
        ]);
    }

    /** @return array<string, mixed> las rutas que guarda la base */
    private function paths(): array
    {
        $report = DB::table('reporte_estudiante')->where('id_reporte_est', $this->reportId)->first();

        return [
            'public_id' => $report->evidencia_public_id,
            'url' => $report->evidencia_url,
            'list' => DB::table('evidencia_reporte')->where('id_reporte_est', $this->reportId)
                ->orderBy('orden')->pluck('ruta')->all(),
            'rejection' => DB::table('solicitud_rectificacion')->where('id_solicitud_rect', $this->requestId)
                ->value('evidencia_public_id'),
        ];
    }

    private function runCommand(array $options = []): string
    {
        // Los seeders de setUp dejan una salida de consola simulada que se tragaría la del comando.
        $this->app->offsetUnset(OutputStyle::class);
        $output = new BufferedOutput();
        Artisan::call('sciem:comprimir-imagenes', $options, $output);

        return $output->fetch();
    }

    private function assertUntouched(array $pathsBefore): void
    {
        $this->assertSame($pathsBefore, $this->paths());

        foreach ($this->originals as $path => $bytes) {
            $this->assertSame($bytes, Storage::disk('local')->get($path));
        }
    }

    public function testByDefaultItOnlySimulates(): void
    {
        $before = $this->paths();
        $files = Storage::disk('local')->allFiles();

        $output = $this->runCommand();

        $this->assertStringContainsString('Se comprimirían: 3. Omitidas: 1. Fallidas: 0.', $output);
        $this->assertStringContainsString(self::SECOND, $output);
        $this->assertUntouched($before);
        $this->assertSame($files, Storage::disk('local')->allFiles());
    }

    public function testDryRunWinsOverApply(): void
    {
        $before = $this->paths();

        $this->runCommand(['--aplicar' => true, '--dry-run' => true]);

        $this->assertUntouched($before);
    }

    public function testApplyCompressesUpdatesEveryColumnAndKeepsTheOriginals(): void
    {
        $output = $this->runCommand(['--aplicar' => true]);
        $after = $this->paths();
        $disk = Storage::disk('local');

        $this->assertStringContainsString('Comprimidas: 3. Omitidas: 1. Fallidas: 0.', $output);
        $this->assertSame($after['list'][0], $after['public_id']);
        $this->assertSame($after['public_id'], $after['url']);
        $this->assertSame(self::PDF, $after['list'][2]);

        foreach ([$after['list'][0], $after['list'][1], $after['rejection']] as $path) {
            $this->assertStringEndsWith('.jpg', $path);
            $this->assertNotContains($path, array_keys($this->originals));
            $info = getimagesize($disk->path($path));
            $this->assertSame(2048, max($info[0], $info[1]));
        }

        // La orientación 6 se aplicó: quedó vertical.
        $this->assertSame([1365, 2048], array_slice(getimagesize($disk->path($after['list'][1])), 0, 2));

        foreach ([self::FIRST, self::SECOND, self::REJECTION] as $path) {
            $disk->assertMissing($path);
            $this->assertSame($this->originals[$path], $disk->get('originales/' . $path));
        }

        $this->assertSame($this->originals[self::PDF], $disk->get(self::PDF));
    }

    public function testASecondRunSkipsEverything(): void
    {
        $this->runCommand(['--aplicar' => true]);
        $paths = $this->paths();
        $files = Storage::disk('local')->allFiles();

        $output = $this->runCommand(['--aplicar' => true]);

        $this->assertStringContainsString('Comprimidas: 0. Omitidas: 4. Fallidas: 0.', $output);
        $this->assertSame($paths, $this->paths());
        $this->assertSame($files, Storage::disk('local')->allFiles());
    }

    public function testAFailureKeepingTheOriginalLeavesFilesAndDatabaseIntact(): void
    {
        $before = $this->paths();
        // Un archivo donde debe ir la carpeta de originales: no se pueden conservar.
        Storage::disk('local')->put('originales', 'x');

        $this->artisan('sciem:comprimir-imagenes', ['--aplicar' => true])->assertExitCode(1);

        $this->assertUntouched($before);
        $this->assertCount(5, Storage::disk('local')->allFiles());
    }

    public function testADatabaseFailureRollsBackThatFileAndContinues(): void
    {
        DB::listen(function ($query): void {
            if (in_array(self::SECOND, $query->bindings, true) && strpos($query->sql, 'update') === 0) {
                throw new RuntimeException('Fallo simulado de la base');
            }
        });

        $output = $this->runCommand(['--aplicar' => true]);
        $after = $this->paths();
        $disk = Storage::disk('local');

        $this->assertStringContainsString('Comprimidas: 2. Omitidas: 1. Fallidas: 1.', $output);
        $this->assertSame(self::SECOND, $after['list'][1]);
        $this->assertSame($this->originals[self::SECOND], $disk->get(self::SECOND));
        $disk->assertMissing('originales/' . self::SECOND);
        // Quedan 2 nuevas, la que falló, el PDF y las 2 originales conservadas.
        $this->assertCount(6, $disk->allFiles());
    }

    public function testTheTimeLimitLeavesTheRestForLater(): void
    {
        // El primer archivo tarda más que el límite de un segundo.
        DB::listen(function ($query): void {
            if (strpos($query->sql, 'update') === 0) {
                usleep(1100000);
            }
        });

        $output = $this->runCommand(['--aplicar' => true, '--limite-segundos' => 1]);

        $this->assertStringContainsString('Comprimidas: 1. Omitidas: 0. Fallidas: 0. Sin revisar por tiempo: 3.', $output);
    }

    public function testOriginalsAreDeletedOnlyWhenAskedAndApplied(): void
    {
        $this->runCommand(['--aplicar' => true]);
        $disk = Storage::disk('local');

        $this->assertStringContainsString('Se borrarían: 3', $this->runCommand(['--borrar-originales' => true]));
        $this->assertCount(3, $disk->allFiles('originales'));

        $this->assertStringContainsString('Borradas: 3', $this->runCommand([
            '--borrar-originales' => true,
            '--aplicar' => true,
        ]));
        $this->assertSame([], $disk->allFiles('originales'));
        $this->assertCount(4, $disk->allFiles());
    }
}
