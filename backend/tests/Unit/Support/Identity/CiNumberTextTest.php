<?php

namespace Tests\Unit\Support\Identity;

use App\Rules\ValidCi;
use App\Support\Identity\CiNumber;
use PHPUnit\Framework\TestCase;

/** CI escrito a mano: el guion separa el complemento y, sin guion, las letras finales lo forman. */
class CiNumberTextTest extends TestCase
{
    /** @dataProvider validTexts */
    public function test_normaliza_el_texto_escrito(string $text, string $canonical): void
    {
        $this->assertSame($canonical, CiNumber::fromString($text)->canonical());
        $this->assertTrue((new ValidCi())->passes('ci', $text));
    }

    public function validTexts(): array
    {
        return [
            'solo número' => ['7894561', '7894561'],
            'con guion' => ['7894561-1B', '7894561-1B'],
            'guion en minúsculas' => ['7894561-1b', '7894561-1B'],
            'espacios alrededor del guion' => [' 7894561 - 1b ', '7894561-1B'],
            'letra pegada' => ['7894561b', '7894561-B'],
            'letra y dígito pegados' => ['7894561B1', '7894561-B1'],
            'letras finales como complemento' => ['78945A1', '78945-A1'],
            'ceros iniciales' => ['0012345', '0012345'],
            'doce en total' => ['1234567890-AB', '1234567890-AB'],
        ];
    }

    /** @dataProvider invalidTexts */
    public function test_rechaza_el_texto_que_no_cumple(string $text): void
    {
        $this->assertNull(CiNumber::tryFromString($text));
        $this->assertFalse((new ValidCi())->passes('ci', $text));
    }

    public function invalidTexts(): array
    {
        return [
            'vacío' => [''],
            'solo guion' => ['-'],
            'letras al inicio' => ['AB123'],
            'letra en el medio' => ['789A45'],
            'letra antes de otro dígito y letra' => ['7894A5B'],
            'complemento de tres' => ['7894561-1BC'],
            'dos guiones' => ['7894561-1-B'],
            'símbolo' => ['7894#561'],
            'trece caracteres' => ['1234567890123'],
        ];
    }

    public function test_la_regla_rechaza_lo_que_no_es_texto(): void
    {
        $this->assertFalse((new ValidCi())->passes('ci', 7894561));
        $this->assertSame(ValidCi::MESSAGE, (new ValidCi())->message());
    }
}
