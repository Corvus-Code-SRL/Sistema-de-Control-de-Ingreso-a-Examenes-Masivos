<?php

namespace App\Services\Maintenance;

use App\Support\Identity\FacePhoto;
use App\Support\Images\ImageCompressor;
use App\Support\Images\ImageMetadata;
use App\Support\Storage\EvidenceStorage;
use App\Support\Storage\IdentityPhotoStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Comprime las fotos ya guardadas (sciem:comprimir-imagenes).
 *
 * Por cada archivo: escribe la versión reducida con un nombre nuevo, copia la original a originales/ y actualiza
 * las rutas en una transacción. La original solo se quita después del commit: un fallo o un corte en cualquier
 * punto deja la base apuntando a un archivo que existe.
 */
class ImageCompressionService
{
    public const ORIGINALS = 'originales';

    private const EVIDENCE_COLUMNS = [
        ['evidencia_reporte', 'ruta'],
        ['reporte_estudiante', 'evidencia_public_id'],
        ['solicitud_rectificacion', 'evidencia_public_id'],
    ];

    private const IDENTITY_COLUMNS = [
        ['identidad_estudiante', 'foto_ruta'],
        ['identidad_estudiante', 'foto_miniatura_ruta'],
    ];

    private ImageCompressor $compressor;

    private EvidenceStorage $evidence;

    public function __construct(ImageCompressor $compressor, EvidenceStorage $evidence)
    {
        $this->compressor = $compressor;
        $this->evidence = $evidence;
    }

    /**
     * @param  int  $timeLimit  segundos; 0 = sin límite
     * @param  callable  $notify  recibe una línea por cada archivo que se comprime o falla
     * @return array{comprimidas: int, omitidas: int, fallidas: int, pendientes: int, ahorro: int}
     */
    public function compress(bool $apply, int $timeLimit, callable $notify): array
    {
        $summary = ['comprimidas' => 0, 'omitidas' => 0, 'fallidas' => 0, 'pendientes' => 0, 'ahorro' => 0];
        $deadline = $timeLimit > 0 ? microtime(true) + $timeLimit : null;

        foreach ($this->storedPaths() as $path => $isIdentity) {
            if ($deadline !== null && microtime(true) >= $deadline) {
                $summary['pendientes']++;

                continue;
            }

            try {
                $saved = $this->compressOne((string) $path, $isIdentity, $apply);
            } catch (Throwable $error) {
                report($error);
                $summary['fallidas']++;
                $notify('FALLÓ ' . $path . ': ' . $error->getMessage());

                continue;
            }

            if ($saved === null) {
                $summary['omitidas']++;

                continue;
            }

            $summary['comprimidas']++;
            $summary['ahorro'] += $saved['antes'] - $saved['despues'];
            $notify(sprintf(
                '%s %s: %d KB -> %d KB',
                $apply ? 'Comprimida' : 'Se comprimiría',
                $path,
                (int) ceil($saved['antes'] / 1024),
                (int) ceil($saved['despues'] / 1024)
            ));
        }

        return $summary;
    }

    /** @return array{archivos: int, bytes: int} originales guardadas; las borra solo si $apply */
    public function purgeOriginals(bool $apply): array
    {
        $disk = Storage::disk('local');
        $files = $disk->allFiles(self::ORIGINALS);
        $bytes = 0;

        foreach ($files as $file) {
            $bytes += (int) $disk->size($file);
        }

        if ($apply && $files !== [] && ! $disk->deleteDirectory(self::ORIGINALS)) {
            throw new RuntimeException('No se pudieron borrar las originales.');
        }

        return ['archivos' => count($files), 'bytes' => $bytes];
    }

    /** @return array<string, bool> ruta => si es una foto de identidad */
    private function storedPaths(): array
    {
        $paths = [];

        foreach ([[self::EVIDENCE_COLUMNS, false], [self::IDENTITY_COLUMNS, true]] as [$columns, $isIdentity]) {
            foreach ($columns as [$table, $column]) {
                foreach (DB::table($table)->whereNotNull($column)->distinct()->pluck($column) as $path) {
                    $paths[$path] = $isIdentity;
                }
            }
        }

        return $paths;
    }

    /** @return array{antes: int, despues: int}|null null si el archivo se deja como está */
    private function compressOne(string $path, bool $isIdentity, bool $apply): ?array
    {
        $location = $isIdentity ? $this->locateIdentityPhoto($path) : $this->evidence->locate($path);

        if ($location === null) {
            return null;
        }

        $disk = Storage::disk($location['disk']);
        $source = $disk->path($path);

        if ($isIdentity && $this->isFacePhotoOutput($source)) {
            return null;
        }

        $result = $this->compressor->compress($source);

        if ($result->status === $result::UNREADABLE) {
            throw new RuntimeException($result->reason);
        }

        if (! $result->isCompressed()) {
            return null;
        }

        $sizes = ['antes' => (int) filesize($source), 'despues' => strlen((string) $result->bytes)];

        if ($apply) {
            $this->replace($disk, $location['disk'], $path, (string) $result->bytes, (string) $result->extension);
        }

        return $sizes;
    }

    private function replace(Filesystem $disk, string $diskName, string $path, string $bytes, string $extension): void
    {
        $source = $disk->path($path);

        // Un archivo creado por otro usuario (p. ej. root) no lo podría leer el servidor web.
        if (function_exists('posix_geteuid') && posix_geteuid() !== fileowner($source)) {
            throw new RuntimeException('el archivo es de otro usuario; ejecute el comando como www-data');
        }

        $newPath = dirname($path) . '/' . Str::random(40) . '.' . $extension;
        $target = $disk->path($newPath);
        $temporary = $target . '.tmp';
        $original = self::ORIGINALS . '/' . ($diskName === 'local' ? '' : $diskName . '/') . $path;
        $backup = Storage::disk('local')->path($original);

        try {
            if (@file_put_contents($temporary, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('no se pudo escribir la imagen nueva');
            }

            @chmod($temporary, fileperms($source) & 0777);

            if (! @rename($temporary, $target)) {
                throw new RuntimeException('no se pudo guardar la imagen nueva');
            }

            if (! is_dir(dirname($backup)) && ! @mkdir(dirname($backup), 0775, true) && ! is_dir(dirname($backup))) {
                throw new RuntimeException('no se pudo crear la carpeta de originales');
            }

            if (! @copy($source, $backup) || md5_file($backup) !== md5_file($source)) {
                throw new RuntimeException('no se pudo conservar la original');
            }

            DB::transaction(function () use ($path, $newPath): void {
                $this->updatePaths($path, $newPath);
            });
        } catch (Throwable $error) {
            foreach ([$temporary, $target, $backup] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            throw $error;
        }

        @unlink($source);
    }

    private function updatePaths(string $old, string $new): void
    {
        // evidencia_url guarda la primera evidencia como ruta (o como URL que la contiene).
        $reports = DB::table('reporte_estudiante')->where('evidencia_public_id', $old)
            ->lockForUpdate()->get(['id_reporte_est', 'evidencia_url']);

        foreach ($reports as $report) {
            DB::table('reporte_estudiante')->where('id_reporte_est', $report->id_reporte_est)->update([
                'evidencia_public_id' => $new,
                'evidencia_url' => str_replace($old, $new, (string) $report->evidencia_url),
            ]);
        }

        $updated = $reports->count();

        foreach (array_merge(self::EVIDENCE_COLUMNS, self::IDENTITY_COLUMNS) as [$table, $column]) {
            if ($table !== 'reporte_estudiante') {
                $updated += DB::table($table)->where($column, $old)->update([$column => $new]);
            }
        }

        if ($updated === 0) {
            throw new RuntimeException('la ruta ya no está en la base');
        }
    }

    /** @return array{disk: string, path: string}|null */
    private function locateIdentityPhoto(string $path): ?array
    {
        $disk = IdentityPhotoStorage::DISK;
        $safe = strpos($path, IdentityPhotoStorage::DIRECTORY . '/') === 0 && strpos($path, '..') === false;

        return $safe && Storage::disk($disk)->exists($path) ? ['disk' => $disk, 'path' => $path] : null;
    }

    /** FacePhoto ya la dejó recortada, sin metadatos y en su tamaño final: no se vuelve a comprimir. */
    private function isFacePhotoOutput(string $source): bool
    {
        $info = @getimagesize($source);

        return $info !== false && $info[2] === IMAGETYPE_JPEG
            && $info[0] <= FacePhoto::WIDTH && $info[1] <= FacePhoto::HEIGHT
            && ! ImageMetadata::read($source, IMAGETYPE_JPEG)['metadata'];
    }
}
