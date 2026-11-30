<?php

namespace App\Support\Http;

use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Cookie que transporta el token de sesión de Sanctum (RNF-02).
 *
 * httpOnly para que ningún script la lea, SameSite=Strict para que el navegador no la envíe desde
 * otro sitio y Path=/api porque solo la API la necesita. Vence junto con el token.
 */
class SessionCookie
{
    private const PATH = '/api';

    public static function name(): string
    {
        return (string) config('sciem.sesion_cookie.nombre');
    }

    public static function make(string $token, ?Carbon $expiresAt): Cookie
    {
        // Sin vencimiento configurado en Sanctum, la cookie dura lo que la ventana del navegador.
        $expire = $expiresAt === null ? 0 : $expiresAt->getTimestamp();

        return self::build($token, $expire);
    }

    public static function forget(): Cookie
    {
        return self::build('', 1);
    }

    private static function build(string $value, int $expire): Cookie
    {
        return new Cookie(
            self::name(),
            $value,
            $expire,
            self::PATH,
            null,
            (bool) config('sciem.sesion_cookie.secure'),
            true,
            false,
            Cookie::SAMESITE_STRICT
        );
    }
}
