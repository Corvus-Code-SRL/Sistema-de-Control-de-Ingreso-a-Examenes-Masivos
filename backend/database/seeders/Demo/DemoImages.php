<?php

namespace Database\Seeders\Demo;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Imágenes neutras generadas con GD para el poblado demo: evidencias de incidencias (una hoja con fórmulas, un
 * celular sobre un pupitre) y una silueta sin rostro para los registros de identidad. Nunca fotos de personas.
 */
final class DemoImages
{
    public function formulaSheet(): UploadedFile
    {
        $image = imagecreatetruecolor(900, 640);
        $paper = imagecolorallocate($image, 250, 248, 240);
        $ink = imagecolorallocate($image, 30, 50, 110);
        $line = imagecolorallocate($image, 200, 210, 230);
        imagefill($image, 0, 0, $paper);

        for ($y = 60; $y < 640; $y += 36) {
            imageline($image, 40, $y, 860, $y, $line);
        }

        $formulas = [
            'lim (1 + 1/n)^n = e', 'd/dx sen(x) = cos(x)', 'INT x^2 dx = x^3/3 + C',
            'f(x) = 3x^2 - 2x + 5', "f'(x) = 6x - 2", 'det(A) = ad - bc', 'x = (-b +- RAIZ(b^2-4ac)) / 2a',
            'S = n(a1 + an) / 2', 'P(A|B) = P(A y B) / P(B)', 'u . v = |u||v| cos(t)',
        ];

        foreach ($formulas as $index => $formula) {
            imagestring($image, 5, 60 + ($index % 2) * 20, 70 + $index * 52, $formula, $ink);
        }

        return $this->save($image, 'evidencia-hoja.png');
    }

    public function phoneOnDesk(): UploadedFile
    {
        $image = imagecreatetruecolor(900, 640);
        $wood = imagecolorallocate($image, 176, 132, 88);
        $grain = imagecolorallocate($image, 150, 108, 70);
        $body = imagecolorallocate($image, 35, 35, 40);
        $screen = imagecolorallocate($image, 70, 120, 180);
        $text = imagecolorallocate($image, 240, 240, 240);
        imagefill($image, 0, 0, $wood);

        for ($y = 20; $y < 640; $y += 28) {
            imageline($image, 0, $y, 900, $y + 12, $grain);
        }

        imagefilledrectangle($image, 330, 120, 570, 560, $body);
        imagefilledrectangle($image, 345, 150, 555, 520, $screen);
        imagestring($image, 4, 372, 300, 'Mensajes (3)', $text);
        imagestring($image, 3, 372, 330, 'respuesta 4: c', $text);

        return $this->save($image, 'evidencia-celular.png');
    }

    public function rejectionNote(): UploadedFile
    {
        $image = imagecreatetruecolor(900, 500);
        $paper = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 20, 20, 20);
        imagefill($image, 0, 0, $paper);
        imagestring($image, 5, 60, 80, 'Acta de revision del examen', $ink);
        imagestring($image, 4, 60, 140, 'Se verifico la evidencia con el auxiliar del ambiente.', $ink);
        imagestring($image, 4, 60, 180, 'El reporte se mantiene.', $ink);

        return $this->save($image, 'rechazo-acta.png');
    }

    /** Silueta sin rostro (480 x 600) para los estudiantes que completan su registro de identidad. */
    public function silhouettePath(int $variant): string
    {
        $image = imagecreatetruecolor(480, 600);
        $tones = [[210, 226, 228], [225, 220, 236], [230, 226, 214]];
        [$r, $g, $b] = $tones[$variant % count($tones)];
        $background = imagecolorallocate($image, $r, $g, $b);
        $figure = imagecolorallocate($image, 120, 136, 140);
        imagefill($image, 0, 0, $background);
        imagefilledellipse($image, 240, 230, 190, 230, $figure);
        imagefilledellipse($image, 240, 600, 420, 330, $figure);

        return $this->save($image, 'silueta-' . $variant . '.png')->getPathname();
    }

    /** @param resource|\GdImage $image */
    private function save($image, string $name): UploadedFile
    {
        $path = storage_path('app/demo/imagenes/' . $name);
        File::ensureDirectoryExists(dirname($path));
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
