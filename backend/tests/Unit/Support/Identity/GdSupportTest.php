<?php

namespace Tests\Unit\Support\Identity;

use PHPUnit\Framework\TestCase;

/**
 * HU-069 recodifica la foto del estudiante con GD: debe leer JPG y PNG y escribir JPEG.
 * Si falla, la imagen de PHP no tiene GD con JPEG (ver docs/security/ci-protegido.md).
 */
class GdSupportTest extends TestCase
{
    public function test_gd_lee_jpg_y_png_y_escribe_jpeg(): void
    {
        $this->assertTrue(function_exists('imagecreatefromjpeg'), 'GD sin soporte de lectura JPEG.');
        $this->assertTrue(function_exists('imagecreatefrompng'), 'GD sin soporte de lectura PNG.');
        $this->assertTrue(function_exists('imagejpeg'), 'GD sin soporte de escritura JPEG.');
    }
}
