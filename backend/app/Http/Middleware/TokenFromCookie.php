<?php

namespace App\Http\Middleware;

use App\Support\Http\SessionCookie;
use Closure;
use Illuminate\Http\Request;

/**
 * Pasa el token de la cookie de sesión a la cabecera Authorization para que `auth:sanctum` lo
 * resuelva igual que un Bearer.
 *
 * Solo si la petición trae X-Requested-With: XMLHttpRequest. Un formulario o enlace de otro sitio no
 * puede poner esa cabecera, así que la cookie sola nunca autentica (defensa CSRF junto con
 * SameSite=Strict). Un Authorization explícito tiene prioridad.
 */
class TokenFromCookie
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->cookies->get(SessionCookie::name());

        if (
            is_string($token)
            && $token !== ''
            && ! $request->headers->has('Authorization')
            && $request->headers->get('X-Requested-With') === 'XMLHttpRequest'
        ) {
            $request->headers->set('Authorization', 'Bearer ' . $token);
        }

        return $next($request);
    }
}
