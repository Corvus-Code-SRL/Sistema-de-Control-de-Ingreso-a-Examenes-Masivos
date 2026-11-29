<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\CiNumber;
use App\Support\Identity\InvalidCiException;
use PHPUnit\Framework\TestCase;

class CiNumberTest extends TestCase
{
    /** @dataProvider validCis */
    public function test_normaliza_a_la_forma_canonica(string $number, ?string $complement, string $canonical): void
    {
        $this->assertSame($canonical, CiNumber::fromParts($number, $complement)->canonical());
    }

    public function validCis(): array
    {
        return [
            'solo número' => ['7894561', null, '7894561'],
            'complemento vacío' => ['7894561', '', '7894561'],
            'complemento en minúsculas' => ['7894561', '1b', '7894561-1B'],
            'conserva ceros iniciales' => ['0012345', null, '0012345'],
            'quita espacios y guiones' => [' 789 4561 ', ' -1B ', '7894561-1B'],
            'espacio duro del celular' => ["7894\u{00A0}561", null, '7894561'],
            'justo 12 en total' => ['1234567890', 'AB', '1234567890-AB'],
            'complemento de una letra' => ['123', 'a', '123-A'],
        ];
    }

    /** @dataProvider invalidCis */
    public function test_rechaza_lo_que_no_cumple_el_formato(string $number, ?string $complement, string $reason): void
    {
        try {
            CiNumber::fromParts($number, $complement);
            $this->fail('Debía rechazar el CI.');
        } catch (InvalidCiException $exception) {
            $this->assertSame($reason, $exception->reason());
        }
    }

    public function invalidCis(): array
    {
        return [
            'vacío' => ['', null, InvalidCiException::EMPTY],
            'solo espacios' => ['   ', '1B', InvalidCiException::EMPTY],
            'letras en el número' => ['78945A1', null, InvalidCiException::NUMBER_FORMAT],
            'complemento de 3' => ['7894561', '1BC', InvalidCiException::COMPLEMENT_FORMAT],
            'complemento con símbolo' => ['7894561', '1#', InvalidCiException::COMPLEMENT_FORMAT],
            'más de 12 en total' => ['12345678901', 'AB', InvalidCiException::TOO_LONG],
            'número de 13' => ['1234567890123', null, InvalidCiException::TOO_LONG],
        ];
    }

    public function test_el_guion_evita_que_dos_ci_distintos_se_confundan(): void
    {
        $this->assertNotSame(
            CiNumber::fromParts('7894561', '1B')->canonical(),
            CiNumber::fromParts('78945611', 'B')->canonical()
        );
    }
}
