<?php

namespace Tests\Feature\Uploads;

use App\Support\Uploads\PhotoLimit;
use Tests\TestCase;

/** El límite de las fotos es uno solo: el frontend, PHP y Apache deben acompañar a config/sciem.php. */
class PhotoLimitTest extends TestCase
{
    private function read(string $path): string
    {
        $full = base_path('../' . $path);

        if (! is_file($full)) {
            $this->markTestSkipped("No está disponible {$path}: solo se revisa con el repositorio completo.");
        }

        return (string) file_get_contents($full);
    }

    private function constant(string $name, string $source): int
    {
        $this->assertSame(1, preg_match("/^export const {$name} = (\d+)$/m", $source, $match));

        return (int) $match[1];
    }

    private function iniMegabytes(string $name, string $source): int
    {
        $this->assertSame(1, preg_match("/^{$name} = (\d+)M$/m", $source, $match));

        return (int) $match[1];
    }

    public function test_el_limite_por_defecto_es_9_mb(): void
    {
        $this->assertSame(9216, PhotoLimit::kilobytes());
        $this->assertSame('9 MB', PhotoLimit::label());
    }

    public function test_el_frontend_usa_los_mismos_limites(): void
    {
        $source = $this->read('frontend/src/config/uploads.ts');

        $this->assertSame(PhotoLimit::kilobytes(), $this->constant('MAX_PHOTO_KB', $source));
        $this->assertSame(config('sciem.uploads.max_report_files'), $this->constant('MAX_REPORT_FILES', $source));
    }

    /** @return array<string, array{0: string}> */
    public function phpSettings(): array
    {
        return [
            'producción' => ['deployment/docker/apache/php-production.ini'],
            'desarrollo' => ['deployment/docker/php/conf.d/sciem-uploads.ini'],
        ];
    }

    /** @dataProvider phpSettings */
    public function test_php_admite_un_reporte_completo(string $path): void
    {
        $ini = $this->read($path);
        $report = config('sciem.uploads.max_report_files') * PhotoLimit::kilobytes();

        $this->assertGreaterThanOrEqual(PhotoLimit::kilobytes(), $this->iniMegabytes('upload_max_filesize', $ini) * 1024);
        $this->assertGreaterThan($report, $this->iniMegabytes('post_max_size', $ini) * 1024);
    }
}
