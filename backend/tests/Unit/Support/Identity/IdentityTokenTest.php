<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\IdentityToken;
use PHPUnit\Framework\TestCase;

class IdentityTokenTest extends TestCase
{
    public function test_genera_32_bytes_url_safe_y_guarda_solo_su_sha256(): void
    {
        $generated = IdentityToken::generate();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $generated['token']);
        $this->assertSame(hash('sha256', $generated['token']), $generated['hash']);
        $this->assertStringNotContainsString($generated['token'], $generated['hash']);
        $this->assertNotSame($generated['token'], IdentityToken::generate()['token']);
    }

    /** @dataProvider tokens */
    public function test_descarta_lo_que_no_puede_ser_un_token(string $token, bool $valid): void
    {
        $this->assertSame($valid, IdentityToken::isWellFormed($token));
    }

    public function tokens(): array
    {
        return [
            'generado' => [IdentityToken::generate()['token'], true],
            'vacío' => ['', false],
            'corto' => ['abc', false],
            'con símbolos' => [str_repeat('a', 42) . '/', false],
            'largo' => [str_repeat('a', 44), false],
            'inyección' => ["' OR 1=1 --" . str_repeat('a', 32), false],
        ];
    }
}
