<?php

namespace Tests\Unit\Support\Images;

use App\Support\Images\CompressionResult;
use App\Support\Images\ImageCompressor;
use App\Support\Images\ImageMetadata;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MakesTestPhotos;

class ImageCompressorTest extends TestCase
{
    use MakesTestPhotos;

    /** @var string[] */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    private function file(string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'comp');
        file_put_contents($path, $bytes);

        return $this->files[] = $path;
    }

    private function compress(string $bytes): CompressionResult
    {
        return (new ImageCompressor(2048, 82))->compress($this->file($bytes));
    }

    private function size(CompressionResult $result): array
    {
        return array_slice(getimagesizefromstring((string) $result->bytes), 0, 2);
    }

    public function testAPortraitPhotoWithAnOrientationTagIsStoredUpright(): void
    {
        // El sensor la guarda acostada (800 × 600) y marca 6: hay que girarla un cuarto.
        $result = $this->compress($this->withOrientation($this->jpegBytes(800, 600), 6));

        $this->assertSame('jpg', $result->extension);
        $this->assertSame([600, 800], $this->size($result));
        $this->assertStringNotContainsString('Exif', (string) $result->bytes);
    }

    public function testMetadataIsRemovedEvenIfTheFileWouldNotShrink(): void
    {
        $result = $this->compress($this->withOrientation($this->jpegBytes(300, 200, 40), 1));

        $this->assertTrue($result->isCompressed());
        $this->assertFalse(ImageMetadata::read($this->file((string) $result->bytes), IMAGETYPE_JPEG)['metadata']);
    }

    public function testATwelveMegapixelPhotoIsReducedToALongEdgeOf2048(): void
    {
        $original = $this->jpegBytes(4000, 3000);
        $result = $this->compress($original);

        $this->assertSame([2048, 1536], $this->size($result));
        $this->assertLessThan(strlen($original) / 2, strlen((string) $result->bytes));
    }

    public function testACompressedPhotoIsNotCompressedAgain(): void
    {
        $first = $this->compress($this->jpegBytes(3000, 2000));
        $second = $this->compress((string) $first->bytes);

        $this->assertSame(CompressionResult::KEPT, $second->status);
        $this->assertSame('ya comprimida', $second->reason);
    }

    public function testAPngWithoutTransparencyBecomesJpeg(): void
    {
        $result = $this->compress($this->pngBytes(2400, 1200));

        $this->assertSame('jpg', $result->extension);
        $this->assertSame([2048, 1024], $this->size($result));
    }

    public function testAPngWithTransparencyStaysPng(): void
    {
        $result = $this->compress($this->pngBytes(2400, 1200, true));

        $this->assertSame('png', $result->extension);
        $this->assertSame([2048, 1024], $this->size($result));
        $image = imagecreatefromstring((string) $result->bytes);
        $this->assertSame(127, imagecolorat($image, 10, 10) >> 24);
    }

    public function testAFileThatWouldNotShrinkIsKept(): void
    {
        $result = $this->compress($this->jpegBytes(600, 400, 60));

        $this->assertSame(CompressionResult::KEPT, $result->status);
        $this->assertNull($result->bytes);
    }

    public function testACorruptImageIsRejected(): void
    {
        $jpeg = $this->jpegBytes(3000, 2000);
        $truncated = $this->compress(substr($jpeg, 0, intdiv(strlen($jpeg), 2)));
        $garbage = $this->compress("\xFF\xD8\xFF" . str_repeat('x', 500));

        $this->assertSame(CompressionResult::UNREADABLE, $truncated->status);
        $this->assertSame(CompressionResult::UNREADABLE, $garbage->status);
    }

    public function testPdfAndOtherFilesAreNotTouched(): void
    {
        $this->assertSame(CompressionResult::KEPT, $this->compress("%PDF-1.4\n%%EOF")->status);
    }

    public function testAnImageOverSixtyFourMegapixelsIsKeptWithoutOpeningIt(): void
    {
        $jpeg = $this->jpegBytes(16, 16);
        $frame = strpos($jpeg, "\xFF\xC0");
        $huge = substr_replace($jpeg, pack('nn', 9000, 9000), $frame + 5, 4);

        $result = $this->compress($huge);

        $this->assertSame('demasiada resolución para procesarla', $result->reason);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testAFiftyMegapixelPhotoFitsAndTheMemoryLimitIsRestored(): void
    {
        ini_set('memory_limit', '1G');
        $path = $this->file($this->jpegBytes(8192, 6144, 85));
        ini_set('memory_limit', '256M');

        $result = (new ImageCompressor(2048, 82))->compress($path);

        $this->assertSame([2048, 1536], $this->size($result));
        $this->assertSame('256M', ini_get('memory_limit'));
    }
}
