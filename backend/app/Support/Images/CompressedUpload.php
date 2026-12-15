<?php

namespace App\Support\Images;

use Illuminate\Http\UploadedFile;

/** Archivo subido cuyo contenido es la foto ya reducida. Su temporal se borra al soltar el objeto. */
final class CompressedUpload extends UploadedFile
{
    public function __destruct()
    {
        if (is_file($this->getPathname())) {
            @unlink($this->getPathname());
        }
    }
}
