<?php

use App\Http\Controllers\Academic\IdentityRegistrationController;
use App\Http\Controllers\Security\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// RouteServiceProvider carga estas rutas con el prefijo y el grupo de middleware `api`.

// El login usa un limitador por código SIS e IP y otro por IP.
// La ruta usa `throttle:login`. La cuota por IP de `throttle:api` la compartiría todo el NAT del campus.
Route::post('auth/login', [AuthController::class, 'login'])
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:login')
    ->name('auth.login');

// HU-069: registro de identidad desde el enlace personal del estudiante, que no tiene cuenta (el token es el
// permiso). El token va en el cuerpo, no en la URL, para que no quede en los registros de acceso. Limiter
// propio por IP y por token; RoutesRequireAuthenticationTest las declara como las únicas otras públicas.
Route::middleware(['identity.headers', 'throttle:identity'])
    ->withoutMiddleware('throttle:api')
    ->prefix('registro-identidad')
    ->group(function () {
        Route::post('consultar', [IdentityRegistrationController::class, 'show'])->name('identity-registration.show');
        Route::post('/', [IdentityRegistrationController::class, 'store'])->name('identity-registration.store');
    });

// Las demás rutas pertenecen al grupo `auth:sanctum`. Cada ruta declara sus excepciones
// a los controles de cuenta activa y cambio de contraseña, que verifica RoutesRequireAuthenticationTest.
// `session.track` vincula la bitácora con la sesión del token.
Route::middleware(['auth:sanctum', 'session.track', 'account.active', 'password.changed'])->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Cada módulo declara sus rutas en routes/api/<modulo>.php.
    foreach (glob(base_path('routes/api/*.php')) as $moduleRoutes) {
        require $moduleRoutes;
    }
});
