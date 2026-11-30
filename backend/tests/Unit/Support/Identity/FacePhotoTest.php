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
        $this->expectExceptionMessage('demasiados píxeles');
        (new FacePhoto(240, 300, 500 * 500))->process($this->image(600, 600));
    }

    public function test_rechaza_un_jpeg_truncado(): void
    {
        $path = $this->image(600, 800);
        file_put_contents($path, substr((string) file_get_contents($path), 0, 200));

        $this->expectException(InvalidFacePhotoException::class);
        (new FacePhoto())->process($path);
    }
}
