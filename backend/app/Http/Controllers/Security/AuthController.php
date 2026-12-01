<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Http\Requests\Security\ChangePasswordRequest;
use App\Http\Requests\Security\ConfirmPasswordRequest;
use App\Http\Requests\Security\LoginRequest;
use App\Http\Resources\Security\AuthSessionResource;
use App\Http\Resources\Security\LogoutResource;
use App\Http\Resources\Security\PasswordChangedResource;
use App\Http\Resources\Security\PasswordConfirmationResource;
use App\Services\Security\AuthService;
use App\Support\Http\SessionCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inicio de sesión, cierre y consulta de la sesión con tokens de Sanctum.
 */
class AuthController extends Controller
{
    private AuthService $auth;

    public function __construct(AuthService $auth)
    {
        $this->auth = $auth;
    }

    /** POST /api/auth/login — el token viaja solo en la cookie httpOnly, nunca en el JSON. */
    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $session = $this->auth->iniciarSesion(
            $validated['cod_sis'],
            $validated['password'],
            (string) $request->ip(),
            $request->userAgent()
        );

        return (new AuthSessionResource($session))
            ->additional(['mensaje' => 'Sesión iniciada correctamente.'])
            ->response()
            ->withCookie(SessionCookie::make($session['token'], $session['expira_en']));
    }

    /** POST /api/auth/logout — revoca solo el token en uso, cierra su sesión y borra la cookie. */
    public function logout(Request $request): JsonResponse
    {
        $this->auth->cerrarSesion($request->user()->currentAccessToken());

        return (new LogoutResource(null))
            ->additional(['mensaje' => 'Sesión cerrada correctamente.'])
            ->response()
            ->withCookie(SessionCookie::forget());
    }

    /** GET /api/auth/yo */
    public function me(Request $request): AuthSessionResource
    {
        $user = $request->user();

        return new AuthSessionResource($this->auth->sesionActual($user, $user->currentAccessToken()));
    }

    /** POST /api/auth/confirmar-password */
    public function confirmPassword(ConfirmPasswordRequest $request): PasswordConfirmationResource
    {
        $user = $request->user();

        $confirmedAt = $this->auth->confirmarPassword(
            $user,
            $request->validated()['password'],
            $user->currentAccessToken()
        );

        return (new PasswordConfirmationResource($confirmedAt))->additional(['mensaje' => 'Contraseña confirmada.']);
    }

    /** POST /api/auth/cambiar-contrasenia */
    public function changePassword(ChangePasswordRequest $request): PasswordChangedResource
    {
        $user = $request->user();
        $validated = $request->validated();

        $this->auth->changePassword(
            $user,
            $validated['contrasenia_actual'],
            $validated['contrasenia_nueva'],
            $user->currentAccessToken()
        );

        return (new PasswordChangedResource(null))->additional(['mensaje' => 'Contraseña actualizada correctamente.']);
    }
}
