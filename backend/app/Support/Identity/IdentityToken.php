<?php

namespace App\Support\Identity;

/**
 * Token del enlace personal de registro de identidad (HU-069).
 *
 * 32 bytes aleatorios en base64 URL-safe (43 caracteres) viajan en la URL del correo. La base guarda
 * solo su SHA-256: quien lea la tabla no puede armar un enlace válido. Como el token ya es aleatorio
 * y largo, no hace falta HMAC ni bcrypt para guardarlo.
 */
final class IdentityToken
{
    private const BYTES = 32;

    /** @return array{token: string, hash: string} el token para la URL y la huella para la base */
    public static function generate(): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');

        return ['token' => $token, 'hash' => self::hash($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Descarta sin consultar la base lo que no puede ser un token (largo o caracteres). */
    public static function isWellFormed(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $token) === 1;
    }
}
