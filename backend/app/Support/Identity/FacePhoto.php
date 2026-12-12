<?php

namespace App\Support\Identity;

/**
 * Revisa y recodifica la foto del rostro (HU-069).
 *
 * No se confía en la extensión ni en el tipo que manda el navegador: se lee el contenido real. Solo
 * entra un JPG o PNG que GD pueda abrir, dentro de los límites de píxeles. La salida siempre es un
 * JPEG nuevo dibujado desde cero por GD, recortado a 4:5, en dos tamaños (800 × 1000 y 320 × 400):
 * no conserva EXIF (ubicación, modelo del celular), ni datos ocultos, ni nada del archivo original.
 *
 * Recibe los límites por constructor (AppServiceProvider): no lee la configuración.
 */
final class FacePhoto
{
    public const WIDTH = 800;
    public const HEIGHT = 1000;
    public const THUMB_WIDTH = 320;
    public const THUMB_HEIGHT = 400;

    private const JPEG_QUALITY = 85;

    private int $minWidth;

    private int $minHeight;

    private int $maxPixels;

    public function __construct(int $minWidth = 240, int $minHeight = 300, int $maxPixels = 20000000)
    {
        $this->minWidth = $minWidth;
        $this->minHeight = $minHeight;
        $this->maxPixels = $maxPixels;
    }

    /**
     * @param string $path archivo temporal subido
     * @return array{foto: string, miniatura: string} bytes de los dos JPEG
     */
    public function process(string $path): array
    {
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw new InvalidFacePhotoException('Formato no permitido. Use JPG o PNG.');
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        $angle = $this->orientationAngle($path, $info[2]);

        // Los límites se aplican a la foto ya derecha: girada un cuarto de vuelta, ancho y alto se cambian.
        if (abs($angle) === 90) {
            [$width, $height] = [$height, $width];
        }

        if ($width < $this->minWidth || $height < $this->minHeight) {
            throw new InvalidFacePhotoException(
                "La foto es muy pequeña. Use una de al menos {$this->minWidth} × {$this->minHeight} píxeles."
            );
        }

        // Se revisa antes de abrirla: una imagen enorme agotaría la memoria al descomprimirla.
        if ($width * $height > $this->maxPixels) {
            throw new InvalidFacePhotoException(sprintf(
                'La foto tiene demasiada resolución (máximo %d MP). Tómela en el modo normal de la cámara.',
                intdiv($this->maxPixels, 1000000)
            ));
        }

        $source = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);

        if ($source === false) {
            throw new InvalidFacePhotoException('Formato no permitido. Use JPG o PNG.');
        }

        $source = $this->rotate($source, $angle);

        try {
            return [
                'foto' => $this->render($source, self::WIDTH, self::HEIGHT),
                'miniatura' => $this->render($source, self::THUMB_WIDTH, self::THUMB_HEIGHT),
            ];
        } finally {
            imagedestroy($source);
        }
    }

    /** Recorte centrado a la proporción del destino, sobre fondo blanco (un PNG puede traer transparencia). */
    private function render(\GdImage $source, int $targetWidth, int $targetHeight): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = $targetWidth / $targetHeight;

        if ($width / $height > $ratio) {
            $cropHeight = $height;
            $cropWidth = (int) round($height * $ratio);
        } else {
            $cropWidth = $width;
            $cropHeight = (int) round($width / $ratio);
        }

        $x = (int) floor(($width - $cropWidth) / 2);
        $y = (int) floor(($height - $cropHeight) / 2);

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, $x, $y, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        ob_start();
        imagejpeg($canvas, null, self::JPEG_QUALITY);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        return $bytes;
    }

    /**
     * Las fotos del celular suelen venir «acostadas» con una marca EXIF que dice cómo girarlas. Como la
     * salida no lleva EXIF, el giro se aplica aquí. Sin la extensión exif, la foto queda como viene.
     */
    private function orientationAngle(string $path, int $type): int
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return 0;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        return [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
    }

    private function rotate(\GdImage $image, int $angle): \GdImage
    {
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }
}
