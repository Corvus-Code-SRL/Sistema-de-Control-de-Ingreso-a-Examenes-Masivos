<?php

use App\Support\Http\CorsOrigins;

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Solo los orígenes de SCIEM_CORS_ORIGENES (por defecto, el frontend de SCIEM_FRONTEND_URL), nunca '*'.
    // Con Apache sirviendo la SPA y la API desde el mismo origen, el navegador no necesita CORS.
    'allowed_origins' => CorsOrigins::parse(
        env('SCIEM_CORS_ORIGENES'),
        (string) env('SCIEM_FRONTEND_URL', 'http://localhost:5173')
    ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Retry-After no es una cabecera que el navegador deje leer a JS entre orígenes: la pantalla
    // de login arma su cuenta regresiva con el de la respuesta 429.
    'exposed_headers' => ['Retry-After'],

    // Segundos que el navegador conserva el resultado del preflight (cada navegador aplica su propio tope).
    // El frontend envía X-Requested-With en todas las peticiones, así que entre orígenes distintos cada
    // llamada, incluidas las consultas periódicas, necesita preflight: con 0 se duplicarían las peticiones.
    'max_age' => (int) env('SCIEM_CORS_MAX_AGE', 600),

    // Activar solo si frontend y API usan orígenes distintos y autenticación por cookie.
    // Nunca combinarlo con un origen '*': los navegadores lo rechazan por seguridad.
    'supports_credentials' => (bool) env('SCIEM_CORS_CREDENCIALES', false),

];
