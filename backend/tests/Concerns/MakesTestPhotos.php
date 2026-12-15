<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;

/** Imágenes reales generadas con GD, con textura para que pesen como una foto. */
trait MakesTestPhotos
{
    protected function jpegBytes(int $width, int $height, int $quality = 95): string
    {
        $image = $this->texturedImage($width, $height);
        ob_start();
        imagejpeg($image, null, $quality);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    protected function pngBytes(int $width, int $height, bool $alpha = false): string
    {
        // Grano distinto en cada píxel: en PNG no se comprime, como una foto guardada en ese formato.
        $image = $this->texturedImage($width, $height);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $grey = 90 + (($x * 7 + $y * 13) % 120) + mt_rand(0, 30);
                imagesetpixel($image, $x, $y, ($grey << 16) | ($grey << 8) | $grey);
            }
        }

        if ($alpha) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $clear = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefilledrectangle($image, 0, 0, intdiv($width, 4), intdiv($height, 4), $clear);
        }

        ob_start();
        imagepng($image, null, 1);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    /** Agrega al JPG un bloque EXIF con la marca de orientación, como hacen los celulares. */
    protected function withOrientation(string $jpeg, int $orientation): string
    {
        $exif = "Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01"
            . pack('n', $orientation) . "\x00\x00\x00\x00\x00\x00";

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    protected function photoUpload(string $bytes, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function texturedImage(int $width, int $height): \GdImage
    {
        mt_srand(11);
        $tile = imagecreatetruecolor(64, 64);

        for ($y = 0; $y < 64; $y++) {
            for ($x = 0; $x < 64; $x++) {
                $grey = max(0, min(255, 120 + (int) (60 * sin($x / 7)) + mt_rand(-25, 25)));
                imagesetpixel($tile, $x, $y, ($grey << 16) | ($grey << 8) | (255 - $grey));
            }
        }

        $image = imagecreatetruecolor($width, $height);
        imagesettile($image, $tile);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, IMG_COLOR_TILED);
        imagedestroy($tile);

        return $image;
    }
}
