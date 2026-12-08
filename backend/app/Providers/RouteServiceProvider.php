<?php

namespace App\Providers;

use App\Support\SisCode;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Destino de los usuarios autenticados que intentan acceder a una ruta para invitados.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Espacio de nombres opcional que se antepone a los controladores declarados en las rutas.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Registra las rutas web y de la API y configura los limitadores de solicitudes.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Define los límites por usuario, IP, código SIS o token según la ruta.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            $user = $this->sanctumUser($request);

            return $user === null
                ? Limit::perMinute(config('sciem.rate_limits.guest'))->by('ip:' . $request->ip())
                : Limit::perMinute(config('sciem.rate_limits.api'))->by('user:' . $user->getKey());
        });

        RateLimiter::for('polling', function (Request $request) {
            $user = $this->sanctumUser($request);

            return Limit::perMinute(config('sciem.rate_limits.polling'))
                ->by($user === null ? 'ip:' . $request->ip() : 'user:' . $user->getKey());
        });

        // El login es público: sin usuario, la clave es el código SIS (ya normalizado) más la IP.
        RateLimiter::for('login', function (Request $request) {
            $codSis = $request->input('cod_sis');
            $account = is_string($codSis) ? SisCode::normalize($codSis) : '';

            return [
                Limit::perMinute(config('sciem.rate_limits.login_account'))
                    ->by('login:' . sha1($account . '|' . $request->ip())),
                Limit::perMinute(config('sciem.rate_limits.login_ip'))->by('login-ip:' . $request->ip()),
            ];
        });

        // HU-069: el registro de identidad es público. Por IP frena a quien prueba tokens al azar (alto: detrás del
        // NAT del campus muchos estudiantes comparten IP); por token frena los reintentos sobre un mismo enlace.
        // El token no se guarda en la clave: solo su sha1.
        RateLimiter::for('identity', function (Request $request) {
            $token = $request->input('token');

            return [
                Limit::perMinute(config('sciem.rate_limits.identidad_ip'))->by('identity-ip:' . $request->ip()),
                Limit::perMinute(config('sciem.rate_limits.identidad_token'))
                    ->by('identity-token:' . sha1(is_string($token) ? $token : '')),
            ];
        });
    }

    /**
     * Se resuelve con el guard de Sanctum para no depender del orden de los middleware: el guard
     * guarda el usuario de la petición, así que si `auth:sanctum` ya corrió no repite la consulta.
     */
    private function sanctumUser(Request $request): ?Authenticatable
    {
        return $request->user('sanctum');
    }
}
