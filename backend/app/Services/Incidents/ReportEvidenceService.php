<?php

namespace App\Services\Incidents;

use App\Models\ReportEvidence;
use App\Support\Images\UploadCompressor;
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

    private UploadCompressor $compressor;

    public function __construct(IncidentEvidenceStorage $storage, UploadCompressor $compressor)
    {
        $this->storage = $storage;
        $this->compressor = $compressor;
    }

    /**
     * Reduce las fotos; va antes de abrir la transacción para no retener filas bloqueadas mientras GD trabaja.
     *
     * @param UploadedFile[] $files
     * @return UploadedFile[]
     */
    public function prepare(array $files): array
    {
        return array_map([$this->compressor, 'prepare'], $files);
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
