<?php

namespace App\Support\Images;

/**
 * Reduce una foto JPG o PNG en el propio servidor: aplica la orientación EXIF, limita el lado largo, quita los
 * metadatos y la recodifica. Un PNG sin transparencia pasa a JPG; con transparencia sigue en PNG.
 *
 * No escribe archivos: devuelve los bytes nuevos o el motivo para conservar la original. GD de producción no lee
 * WebP, así que ese formato, como el PDF, se conserva tal cual.
 */
final class ImageCompressor
{
    /** Por encima de esto no se abre la imagen: no cabe en memoria. */
    private const MAX_PIXELS = 64000000;

    /** Entre este tamaño y MAX_PIXELS, el límite de memoria sube solo mientras se procesa la imagen. */
    private const LARGE_PIXELS = 30000000;

    private const LARGE_MEMORY_BYTES = 402653184;

    private const LARGE_MEMORY_LIMIT = '384M';

    /** Sin reducir dimensiones ni metadatos que quitar, recodificar solo compensa si ahorra al menos el 10 %. */
    private const MIN_GAIN = 0.9;

    private int $maxEdge;

    private int $quality;

    public function __construct(int $maxEdge = 2048, int $quality = 82)
    {
        $this->maxEdge = $maxEdge;
        $this->quality = $quality;
    }

    public function compress(string $path): CompressionResult
    {
        $info = @getimagesize($path);

        if ($info === false) {
            return $this->looksLikeImage($path)
                ? CompressionResult::unreadable()
                : CompressionResult::kept('no es una imagen JPG ni PNG');
        }

        [$width, $height, $type] = [(int) $info[0], (int) $info[1], (int) $info[2]];

        if ($type !== IMAGETYPE_JPEG && $type !== IMAGETYPE_PNG) {
            return CompressionResult::kept('formato que no se recodifica');
        }

        if ($width * $height > self::MAX_PIXELS) {
            return CompressionResult::kept('demasiada resolución para procesarla');
        }

        $marks = ImageMetadata::read($path, $type);

        if ($this->isAlreadyCompressed($type, max($width, $height), $marks)) {
            return CompressionResult::kept('ya comprimida');
        }

        return $this->withMemoryFor($width * $height, function () use ($path, $type, $width, $height, $marks) {
            return $this->recode($path, $type, max($width, $height), $marks['metadata']);
        });
    }

    private function isAlreadyCompressed(int $type, int $longEdge, array $marks): bool
    {
        return $type === IMAGETYPE_JPEG && $longEdge <= $this->maxEdge && ! $marks['metadata']
            && $marks['quality'] !== null && $marks['quality'] <= $this->quality;
    }

    private function recode(string $path, int $type, int $longEdge, bool $hasMetadata): CompressionResult
    {
        $image = $this->decode($path, $type);

        if ($image === null) {
            return CompressionResult::unreadable();
        }

        // Primero se reduce y después se gira: girar la imagen completa duplicaría la memoria.
        $image = $this->downscale($image);
        $image = $type === IMAGETYPE_JPEG ? $this->orient($image, $path) : $image;
        $transparent = $type === IMAGETYPE_PNG && $this->hasTransparency($image);
        $bytes = $this->encode($image, $transparent);
        imagedestroy($image);

        $decoded = $bytes === '' ? false : @imagecreatefromstring($bytes);

        if ($decoded === false) {
            return CompressionResult::kept('la recodificación falló');
        }

        imagedestroy($decoded);

        if (! $hasMetadata) {
            $original = (int) filesize($path);
            $limit = $longEdge > $this->maxEdge ? $original - 1 : (int) ($original * self::MIN_GAIN);

            if (strlen($bytes) > $limit) {
                return CompressionResult::kept('no se reduciría');
            }
        }

        return CompressionResult::compressed($bytes, $transparent ? 'png' : 'jpg');
    }

    private function decode(string $path, int $type): ?\GdImage
    {
        // Con el valor por defecto, un JPG cortado se abre con la parte faltante en gris.
        $previous = ini_set('gd.jpeg_ignore_warning', '0');

        try {
            $image = $type === IMAGETYPE_JPEG ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
        } finally {
            if ($previous !== false) {
                ini_set('gd.jpeg_ignore_warning', $previous);
            }
        }

        if ($image === false) {
            return null;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    private function downscale(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = $this->maxEdge / max($width, $height);

        if ($scale >= 1) {
            return $image;
        }

        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);

        return $canvas;
    }

    private function orient(\GdImage $image, string $path): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$orientation] ?? 0;

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);

            if ($rotated !== false) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        // Las orientaciones 2, 4, 5 y 7 además son un reflejo.
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    private function hasTransparency(\GdImage $image): bool
    {
        for ($y = 0, $height = imagesy($image); $y < $height; $y++) {
            for ($x = 0, $width = imagesx($image); $x < $width; $x++) {
                if ((imagecolorat($image, $x, $y) >> 24) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private function encode(\GdImage $image, bool $transparent): string
    {
        ob_start();

        if ($transparent) {
            imagesavealpha($image, true);
            imagepng($image, null, 9);
        } else {
            imagejpeg($image, null, $this->quality);
        }

        return (string) ob_get_clean();
    }

    /** El límite se cambia solo para la petición o el comando en curso y se restaura al terminar. */
    private function withMemoryFor(int $pixels, callable $work): CompressionResult
    {
        $previous = (string) ini_get('memory_limit');
        $raise = $pixels > self::LARGE_PIXELS && $previous !== '-1'
            && $this->bytesOf($previous) < self::LARGE_MEMORY_BYTES;

        if ($raise) {
            ini_set('memory_limit', self::LARGE_MEMORY_LIMIT);
        }

        try {
            return $work();
        } finally {
            if ($raise) {
                ini_set('memory_limit', $previous);
            }
        }
    }

    private function bytesOf(string $limit): int
    {
        $units = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];

        return (int) $limit * ($units[strtolower(substr($limit, -1))] ?? 1);
    }

    private function looksLikeImage(string $path): bool
    {
        $head = (string) @file_get_contents($path, false, null, 0, 8);

        return strncmp($head, "\xFF\xD8\xFF", 3) === 0 || $head === "\x89PNG\r\n\x1a\n";
    }
}
