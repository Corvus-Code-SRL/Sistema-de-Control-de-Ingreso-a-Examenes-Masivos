<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de las rutas públicas del registro de identidad (HU-069):
 * - Cache-Control: no-store — ni el navegador ni un proxy guardan los datos del estudiante.
 * - Referrer-Policy: no-referrer — el token nunca sale hacia otro sitio en la cabecera Referer.
 * - X-Content-Type-Options: nosniff.
 */
class IdentityRegistrationHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
