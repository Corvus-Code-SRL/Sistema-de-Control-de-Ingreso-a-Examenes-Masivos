<?php

namespace Tests\Unit\Support;

use App\Support\Http\CorsOrigins;
use PHPUnit\Framework\TestCase;

/** Los orígenes de CORS salen de SCIEM_CORS_ORIGENES y, sin ella, del frontend. */
class CorsOriginsTest extends TestCase
{
    private const FRONTEND = 'https://sciem.example.edu';

    public function test_sin_variable_usa_solo_el_frontend(): void
    {
        $this->assertSame([self::FRONTEND], CorsOrigins::parse(null, self::FRONTEND));
        $this->assertSame([self::FRONTEND], CorsOrigins::parse('', self::FRONTEND));
        $this->assertSame([self::FRONTEND], CorsOrigins::parse('   ', self::FRONTEND));
    }

    public function test_acepta_varios_origenes_separados_por_coma(): void
    {
        $this->assertSame(
            ['https://sciem.example.edu', 'https://admin.example.edu'],
            CorsOrigins::parse('https://sciem.example.edu, https://admin.example.edu', 'https://otro.example.edu')
        );
    }

    public function test_quita_espacios_barras_finales_vacios_y_repetidos(): void
    {
        $this->assertSame(
            ['https://a.example.edu', 'https://b.example.edu'],
            CorsOrigins::parse(' https://a.example.edu/ ,, https://b.example.edu//,https://a.example.edu', self::FRONTEND)
        );
    }

    public function test_la_variable_tiene_prioridad_sobre_el_frontend(): void
    {
        $this->assertSame(
            ['https://admin.example.edu'],
            CorsOrigins::parse('https://admin.example.edu', self::FRONTEND)
        );
    }

    public function test_no_permite_comodin_como_origen(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CorsOrigins::parse('*', self::FRONTEND);
    }
}
