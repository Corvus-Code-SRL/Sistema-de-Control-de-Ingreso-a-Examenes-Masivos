<?php

use App\Http\Controllers\Academic\IdentityRegistrationController;
use App\Http\Controllers\Security\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// El login es la única ruta pública de la API. Tiene su propio limiter (por código SIS + IP y por IP),
// así que no pasa por `throttle:api`: su cuota por IP la compartiría todo el NAT del campus.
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
        Route::post('foto', [IdentityRegistrationController::class, 'photo'])->name('identity-registration.photo');
        Route::post('/', [IdentityRegistrationController::class, 'store'])->name('identity-registration.store');
    });

// Todo lo demás exige el token de Sanctum, una cuenta ACTIVA y la contraseña temporal ya cambiada.
// Un módulo nuevo queda protegido sin tocar nada aquí; RoutesRequireAuthenticationTest falla si
// alguna ruta queda fuera de este grupo.
Route::middleware(['auth:sanctum', 'account.active', 'password.changed'])->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Cada módulo declara sus rutas en routes/api/<modulo>.php.
    foreach (glob(base_path('routes/api/*.php')) as $moduleRoutes) {
        require $moduleRoutes;
    }
});
