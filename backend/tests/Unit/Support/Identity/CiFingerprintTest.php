<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiKeyring;
use App\Support\Identity\CiNumber;
use PHPUnit\Framework\TestCase;

class CiFingerprintTest extends TestCase
{
    private const HMAC = 'base64:cHJ1ZWJhcy1zY2llbS1obWFjLW5vLXVzYXItZW4tcHI=';
    private const CIPHER = 'base64:cHJ1ZWJhcy1zY2llbS1jaWZyYWRvLW5vLXVzYXItZW4=';

    private function fingerprint(string $hmac = self::HMAC): CiFingerprint
    {
        return new CiFingerprint(new CiKeyring($hmac, self::CIPHER));
    }

    public function test_la_huella_es_hmac_sha256_en_hexadecimal_y_no_contiene_el_ci(): void
    {
        $hash = $this->fingerprint()->of(CiNumber::fromParts('7894561', '1B'));

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertSame(hash_hmac('sha256', '7894561-1B', (string) base64_decode(substr(self::HMAC, 7))), $hash);
        $this->assertStringNotContainsString('7894561', $hash);
        $this->assertNotSame(hash('sha256', '7894561-1B'), $hash);
    }

    public function test_el_mismo_ci_escrito_distinto_da_la_misma_huella(): void
    {
        $fingerprint = $this->fingerprint();

        $this->assertSame(
            $fingerprint->of(CiNumber::fromParts('7894561', '1B')),
            $fingerprint->of(CiNumber::fromParts(' 789 4561', '1b'))
        );
    }

    public function test_otra_clave_da_otra_huella(): void
    {
        $ci = CiNumber::fromParts('7894561');

        $this->assertNotSame($this->fingerprint()->of($ci), $this->fingerprint(CiKeyring::generate())->of($ci));
    }

    public function test_check_devuelve_los_tres_resultados_de_la_puerta(): void
    {
        $fingerprint = $this->fingerprint();
        $stored = $fingerprint->of(CiNumber::fromParts('7894561', '1B'));

        $this->assertSame(CiFingerprint::COINCIDE, $fingerprint->check($stored, CiNumber::fromParts('7894561', '1b')));
        $this->assertSame(CiFingerprint::NO_COINCIDE, $fingerprint->check($stored, CiNumber::fromParts('7894561')));
        $this->assertSame(CiFingerprint::NO_REGISTRADO, $fingerprint->check(null, CiNumber::fromParts('7894561')));
        $this->assertSame(CiFingerprint::NO_REGISTRADO, $fingerprint->check('', CiNumber::fromParts('7894561')));
    }
}
