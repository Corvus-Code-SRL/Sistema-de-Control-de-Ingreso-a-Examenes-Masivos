<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\CiCipher;
use App\Support\Identity\CiKeyring;
use App\Support\Identity\CiNumber;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CiCipherTest extends TestCase
{
    private function cipher(?string $cipherKey = null): CiCipher
    {
        return new CiCipher(new CiKeyring(
            'base64:cHJ1ZWJhcy1zY2llbS1obWFjLW5vLXVzYXItZW4tcHI=',
            $cipherKey ?? 'base64:cHJ1ZWJhcy1zY2llbS1jaWZyYWRvLW5vLXVzYXItZW4='
        ));
    }

    public function test_cifra_y_descifra_la_forma_canonica(): void
    {
        $payload = $this->cipher()->encrypt(CiNumber::fromParts(' 789 4561', '1b'));

        $this->assertStringNotContainsString('7894561', $payload);
        $this->assertStringNotContainsString('7894561', (string) base64_decode($payload));
        $this->assertSame('7894561-1B', $this->cipher()->decrypt($payload));
    }

    public function test_el_mismo_ci_cifrado_dos_veces_da_textos_distintos(): void
    {
        $ci = CiNumber::fromParts('7894561');

        $this->assertNotSame($this->cipher()->encrypt($ci), $this->cipher()->encrypt($ci));
    }

    public function test_un_texto_alterado_no_se_descifra(): void
    {
        $payload = json_decode((string) base64_decode($this->cipher()->encrypt(CiNumber::fromParts('7894561'))), true);
        $payload['value'] = base64_encode('otro-ci');

        $this->expectException(RuntimeException::class);
        $this->cipher()->decrypt(base64_encode((string) json_encode($payload)));
    }

    public function test_con_otra_clave_no_se_descifra(): void
    {
        $payload = $this->cipher()->encrypt(CiNumber::fromParts('7894561'));

        $this->expectException(RuntimeException::class);
        $this->cipher(CiKeyring::generate())->decrypt($payload);
    }
}
