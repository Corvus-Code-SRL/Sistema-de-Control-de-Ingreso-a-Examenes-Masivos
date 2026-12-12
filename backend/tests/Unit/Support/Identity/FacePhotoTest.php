<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\FacePhoto;
use App\Support\Identity\InvalidFacePhotoException;
use PHPUnit\Framework\TestCase;

class FacePhotoTest extends TestCase
{
    /** @var array<int, string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function image(int $width, int $height, string $type = 'jpeg'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
        $path = tempnam(sys_get_temp_dir(), 'foto');
        $type === 'png' ? imagepng($image, $path) : imagejpeg($image, $path);
        imagedestroy($image);

        return $this->files[] = $path;
    }

    public function test_recodifica_a_jpeg_en_dos_tamanos(): void
    {
        $result = (new FacePhoto())->process($this->image(1200, 900, 'png'));

        $this->assertSame([800, 1000, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($result['foto']), 0, 3));
        $this->assertSame([320, 400, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($result['miniatura']), 0, 3));
    }

    public function test_rechaza_contenido_que_no_es_imagen(): void
    {
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, "GIF89a<?php system('id'); ?>");

        $this->expectException(InvalidFacePhotoException::class);
        $this->expectExceptionMessage('Formato no permitido');
        (new FacePhoto())->process($path);
    }

    public function test_rechaza_una_imagen_chica(): void
    {
        $this->expectException(InvalidFacePhotoException::class);
        (new FacePhoto(240, 300))->process($this->image(200, 200));
    }

    public function test_rechaza_demasiados_pixeles_antes_de_abrirla(): void
    {
        $this->expectException(InvalidFacePhotoException::class);
        $this->expectExceptionMessage('demasiada resolución (máximo 1 MP)');
        (new FacePhoto(240, 300, 1000000))->process($this->image(1100, 1000));
    }

    /**
     * JPEG guardado «acostado», como lo deja un celular en vertical: la mitad izquierda es roja y la marca EXIF
     * 6 pide girarlo un cuarto de vuelta, así que derecho la mitad roja queda arriba.
     */
    private function sidewaysPhoto(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 220, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2) + 1, 0, $width, $height, imagecolorallocate($image, 0, 0, 220));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        // APP1 con un TIFF mínimo: una sola entrada, Orientation (0x0112) = 6.
        $tiff = 'II' . pack('vVvvvVvvV', 42, 8, 1, 0x0112, 3, 1, 6, 0, 0);
        $payload = "Exif\0\0" . $tiff;
        $segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;

        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));

        return $path;
    }

    public function test_guarda_derecha_una_foto_vertical_y_le_quita_los_metadatos(): void
    {
        $this->assertTrue(function_exists('exif_read_data'), 'Falta la extensión exif en la imagen de PHP.');
        $path = $this->sidewaysPhoto(1000, 800);
        $this->assertSame(6, exif_read_data($path)['Orientation']);

        $bytes = (new FacePhoto())->process($path)['foto'];

        $result = imagecreatefromstring($bytes);
        $top = imagecolorsforindex($result, imagecolorat($result, 400, 100));
        $bottom = imagecolorsforindex($result, imagecolorat($result, 400, 900));
        imagedestroy($result);

        $this->assertGreaterThan($top['blue'], $top['red']);
        $this->assertGreaterThan($bottom['red'], $bottom['blue']);
        $this->assertStringNotContainsString('Exif', $bytes);
    }

    public function test_el_tamano_minimo_se_mide_con_la_foto_ya_derecha(): void
    {
        $result = (new FacePhoto(240, 300))->process($this->sidewaysPhoto(300, 240));

        $this->assertNotSame('', $result['foto']);
    }

    public function test_rechaza_un_jpeg_truncado(): void
    {
        $path = $this->image(600, 800);
        file_put_contents($path, substr((string) file_get_contents($path), 0, 200));

        $this->expectException(InvalidFacePhotoException::class);
        (new FacePhoto())->process($path);
    }
}
