<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\CiKeyring;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CiKeyringTest extends TestCase
{
    public function test_entrega_las_dos_claves_decodificadas(): void
    {
        $hmac = CiKeyring::generate();
        $cipher = CiKeyring::generate();
        $keys = new CiKeyring($hmac, $cipher, CiKeyring::generate());

        $this->assertSame(base64_decode(substr($hmac, 7)), $keys->hmacKey());
        $this->assertSame(base64_decode(substr($cipher, 7)), $keys->cipherKey());
    }

    public function test_se_puede_construir_sin_claves_y_falla_al_usarlas(): void
    {
        $keys = new CiKeyring('', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SCIEM_CI_HMAC_CLAVE');
        $keys->hmacKey();
    }

    /** @dataProvider badPairs */
    public function test_rechaza_claves_invalidas(string $hmac, string $cipher, string $appKey, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new CiKeyring($hmac, $cipher, $appKey))->cipherKey();
    }

    public function badPairs(): array
    {
        $a = 'base64:' . base64_encode(str_repeat('a', 32));
        $b = 'base64:' . base64_encode(str_repeat('b', 32));

        return [
            'hmac corta' => ['base64:' . base64_encode('corta'), $b, '', 'SCIEM_CI_HMAC_CLAVE'],
            'cifrado ausente' => [$a, '', '', 'SCIEM_CI_CIFRADO_CLAVE'],
            'base64 inválida' => [$a, 'base64:%%%', '', 'SCIEM_CI_CIFRADO_CLAVE'],
            'iguales entre sí' => [$a, $a, '', 'distintas'],
            'hmac igual a APP_KEY' => [$a, $b, $a, 'APP_KEY'],
            'cifrado igual a APP_KEY' => [$a, $b, $b, 'APP_KEY'],
        ];
    }

    public function test_genera_claves_de_32_bytes_distintas(): void
    {
        $first = CiKeyring::generate();

        $this->assertSame(32, strlen((string) base64_decode(substr($first, 7), true)));
        $this->assertNotSame($first, CiKeyring::generate());
    }
}
