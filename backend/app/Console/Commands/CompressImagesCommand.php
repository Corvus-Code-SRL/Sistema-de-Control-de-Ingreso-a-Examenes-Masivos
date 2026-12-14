<?php

namespace App\Console\Commands;

use App\Services\Maintenance\ImageCompressionService;
use Illuminate\Console\Command;

/** php artisan sciem:comprimir-imagenes — comprime las fotos ya guardadas. Sin --aplicar solo simula. */
class CompressImagesCommand extends Command
{
    protected $signature = 'sciem:comprimir-imagenes
        {--aplicar : Comprime de verdad; las originales quedan en storage/app/originales}
        {--dry-run : Solo muestra lo que haría (predeterminado)}
        {--borrar-originales : No comprime: borra las originales guardadas (con --aplicar)}
        {--limite-segundos=0 : Deja de tomar archivos nuevos pasado este tiempo (0 = sin límite)}';

    protected $description = 'Comprime las fotos de evidencia, rectificación e identidad ya guardadas';

    public function handle(ImageCompressionService $service): int
    {
        $apply = $this->option('aplicar') && ! $this->option('dry-run');

        if (! $apply) {
            $this->warn('Simulación: no se cambia nada. Use --aplicar para ejecutar.');
        }

        if ($this->option('borrar-originales')) {
            $originals = $service->purgeOriginals($apply);
            $this->info(sprintf(
                '%s: %d originales (%s).',
                $apply ? 'Borradas' : 'Se borrarían',
                $originals['archivos'],
                $this->size($originals['bytes'])
            ));

            return self::SUCCESS;
        }

        $summary = $service->compress($apply, (int) $this->option('limite-segundos'), function (string $line): void {
            $this->line($line);
        });

        $this->info(sprintf(
            '%s: %d. Omitidas: %d. Fallidas: %d. Sin revisar por tiempo: %d. %s: %s.',
            $apply ? 'Comprimidas' : 'Se comprimirían',
            $summary['comprimidas'],
            $summary['omitidas'],
            $summary['fallidas'],
            $summary['pendientes'],
            $apply ? 'Ahorro' : 'Ahorro estimado',
            $this->size($summary['ahorro'])
        ));

        return $summary['fallidas'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1) . ' MB'
            : number_format($bytes / 1024, 1) . ' KB';
    }
}
