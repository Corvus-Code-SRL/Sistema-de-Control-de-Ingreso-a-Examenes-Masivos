<?php

namespace App\Support\Images;

use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Prepara una foto subida antes de guardarla. Devuelve un UploadedFile con la versión reducida o, si no se
 * puede o no conviene, el original ya validado: comprimir nunca impide la subida.
 */
class UploadCompressor
{
    private ImageCompressor $compressor;

    public function __construct(ImageCompressor $compressor)
    {
        $this->compressor = $compressor;
    }

    public function prepare(UploadedFile $file): UploadedFile
    {
        try {
            $result = $this->compressor->compress((string) $file->getRealPath());

            if (! $result->isCompressed()) {
                return $file;
            }

            $path = tempnam(sys_get_temp_dir(), 'sciem_foto_');

            if ($path === false || file_put_contents($path, $result->bytes) !== strlen((string) $result->bytes)) {
                return $file;
            }

            $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) . '.' . $result->extension;
            $mime = $result->extension === 'png' ? 'image/png' : 'image/jpeg';

            return new CompressedUpload($path, $name, $mime, null, true);
        } catch (Throwable $error) {
            report($error);

            return $file;
        }
    }
}
