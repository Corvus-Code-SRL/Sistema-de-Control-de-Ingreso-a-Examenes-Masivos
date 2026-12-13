<?php

namespace App\Services\Incidents;

use App\Models\ReportEvidence;
use App\Support\Storage\IncidentEvidenceStorage;
use Illuminate\Http\UploadedFile;

/**
 * Guarda los archivos de evidencia de un reporte (hasta tres) y los registra en `evidencia_reporte`.
 *
 * Los archivos no participan en la transacción de PostgreSQL: quien abre la transacción recibe en `$paths` cada
 * ruta apenas se sube y llama a discard() si algo falla.
 */
class ReportEvidenceService
{
    private IncidentEvidenceStorage $storage;

    public function __construct(IncidentEvidenceStorage $storage)
    {
        $this->storage = $storage;
    }

    /**
     * @param UploadedFile[] $files en el orden en que se mostrarán
     * @param string[] $paths se va llenando archivo por archivo
     */
    public function upload(array $files, array &$paths): void
    {
        foreach ($files as $file) {
            $paths[] = $this->storage->store($file);
        }
    }

    /** @param string[] $paths */
    public function record(int $reportId, array $paths): void
    {
        foreach (array_values($paths) as $index => $path) {
            ReportEvidence::create(['id_reporte_est' => $reportId, 'ruta' => $path, 'orden' => $index + 1]);
        }
    }

    /** @param string[] $paths */
    public function discard(array $paths): void
    {
        foreach ($paths as $path) {
            $this->storage->delete($path);
        }
    }
}
