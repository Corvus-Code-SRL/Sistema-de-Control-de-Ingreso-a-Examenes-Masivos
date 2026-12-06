<?php

namespace Database\Seeders\Demo;

use App\Models\Role;
use App\Models\User;
use App\Services\Security\AuthService;
use App\Services\Security\UserRoleService;
use App\Services\Security\UserService;
use App\Support\SystemActor;
use Carbon\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Cuentas del poblado demo, todas por UserService (registro), UserRoleService (cambios de rol) y AuthService
 * (primer ingreso y cambio de la contraseña temporal por SCIEM_DEMO_PASSWORD).
 */
final class DemoAccountsSeeder
{
    public const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) '
        . 'Chrome/131.0 Safari/537.36';
    public const PHONE_BROWSER = 'Mozilla/5.0 (Linux; Android 14; SM-A256E) AppleWebKit/537.36 (KHTML, like Gecko) '
        . 'Chrome/131.0 Mobile Safari/537.36';

    /** Cuentas con nombre fijo: clave => [nombre, paterno, materno, código, rol, alta relativa a hoy]. */
    private const FIXED = [
        'admin' => ['Verónica', 'Rojas', 'Aliaga', 'ADM6482915', 'Administrador', '-330 days'],
        'admin2' => ['Néstor', 'Villarroel', 'Céspedes', 'ADM5139074', 'Administrador', '-329 days'],
        'teacher' => ['Marcelo', 'Quispe', 'Vargas', '10458', 'Docente', '-320 days'],
        'collaborator' => ['Patricia', 'Torrico', 'Ledezma', '10733', 'Docente', '-318 days'],
        'inactive' => ['Rubén', 'Choque', 'Flores', '10291', 'Docente', '-316 days'],
        'assistant' => ['Daniela', 'Huanca', 'Mendoza', '202100317', 'Auxiliar', '-300 days'],
        'assistant2' => ['Joel', 'Apaza', 'Colque', '202200584', 'Auxiliar', '-299 days'],
        'two_roles' => ['Gonzalo', 'Siles', 'Torrico', '201900742', 'Auxiliar', '-310 days'],
        'no_role' => ['Lucía', 'Céspedes', 'Arnez', '10877', null, '-20 days'],
        'pending' => ['Wilson', 'Mamani', 'Copa', '202000913', 'Auxiliar', '-2 days'],
    ];

    private DemoContext $context;
    private UserService $users;
    private UserRoleService $roles;
    private AuthService $auth;

    public function __construct(DemoContext $context)
    {
        $this->context = $context;
        $this->users = app(UserService::class);
        $this->roles = app(UserRoleService::class);
        $this->auth = app(AuthService::class);
    }

    public function run(): void
    {
        $systemId = (string) app(SystemActor::class)->id();

        foreach (self::FIXED as $key => [$name, $paternal, $maternal, $code, $role, $when]) {
            $actor = $key === 'admin' ? $systemId : $this->context->account('admin')->id_usuario;
            $user = $this->register(
                ['nombre' => $name, 'apellido_paterno' => $paternal, 'apellido_materno' => $maternal],
                $code,
                $role,
                $actor,
                $this->context->day($when, '09:' . sprintf('%02d', count($this->context->accounts) * 4))
            );
            $this->context->accounts[$key] = $user;
        }

        $this->registerGuest();
        $this->registerFiller();
        $this->changeRoles();
        $this->activateAccounts();
    }

    private function registerGuest(): void
    {
        $moment = $this->context->day('-200 days', '10:15');
        $temporary = $this->temporaryPassword();
        $guest = $this->context->clock->run($moment, function () use ($temporary) {
            return $this->users->registrar([
                'sin_codigo_sis' => true,
                'cod_invitado' => $this->users->suggestGuestCode(),
                'nombre' => 'Ximena',
                'apellido_paterno' => 'Salazar',
                'apellido_materno' => 'Ríos',
                'correo' => 'ximena.salazar@example.test',
                'contrasenia_temporal' => $temporary,
            ], $this->context->account('admin')->id_usuario);
        });

        $this->temporaryPasswords[$guest->id_usuario] = $temporary;
        $this->registeredAt[$guest->id_usuario] = $moment;
        $this->context->accounts['guest'] = $guest->fresh();
    }

    private function registerFiller(): void
    {
        $used = array_map(fn ($row) => $row[3], self::FIXED);
        $admin = $this->context->account('admin')->id_usuario;
        $teachers = max(0, $this->context->profile->teachers - 3);
        $assistants = max(0, $this->context->profile->assistants - 2);

        for ($i = 0; $i < $teachers; $i++) {
            do {
                $code = (string) $this->context->pool->int(10100, 19899);
            } while (in_array($code, $used, true) || $code === '10611');
            $used[] = $code;
            $when = $this->context->day('-' . (300 - $i % 40) . ' days', sprintf('%02d:%02d', 8 + $i % 9, $i % 60));
            $person = $this->context->pool->person();
            $this->context->teachers[] = $this->register($person, $code, 'Docente', $admin, $when);
        }

        for ($i = 0; $i < $assistants; $i++) {
            $code = $this->context->pool->studentSis($this->context->pool->int(2018, 2022));
            $when = $this->context->day('-' . (280 - $i) . ' days', sprintf('%02d:%02d', 9 + $i % 8, ($i * 7) % 60));
            $person = $this->context->pool->person();
            $this->context->assistants[] = $this->register($person, $code, 'Auxiliar', $admin, $when);
        }
    }

    /** Historial de roles: un Auxiliar que pasa a Docente. */
    private function changeRoles(): void
    {
        $admin2 = $this->context->account('admin2')->id_usuario;

        $this->context->clock->run($this->context->day('-120 days', '11:20'), function () use ($admin2) {
            $this->roles->assignRole($this->context->account('two_roles'), $this->roleId('Docente'), $admin2);
        });
    }

    /**
     * El Docente aprobador deja la docencia hace más de 180 días: la Central de riesgo lo muestra como inactivo.
     * Se llama al final, cuando ya registró su grupo y aprobó su incidencia.
     */
    public function retireInactiveTeacher(): void
    {
        $admin2 = $this->context->account('admin2')->id_usuario;
        $user = $this->context->account('inactive')->fresh();

        $this->context->clock->run($this->context->day('-199 days', '16:40'), function () use ($admin2, $user) {
            $this->roles->assignRole($user, $this->roleId('Administrador'), $admin2);
        });
        $this->context->accounts['inactive'] = $user->fresh();
    }

    /** Primer ingreso de cada cuenta: cambia la contraseña temporal por la demo. La cuenta «pending» no. */
    private function activateAccounts(): void
    {
        $skipped = [$this->context->account('pending')->id_usuario, $this->context->account('no_role')->id_usuario];
        $all = array_merge(
            array_values($this->context->accounts),
            $this->context->teachers,
            $this->context->assistants
        );

        foreach ($all as $user) {
            if (in_array($user->id_usuario, $skipped, true)) {
                continue;
            }

            $user = $user->fresh();
            $moment = $this->registeredAt[$user->id_usuario]->copy()->addHours(2);
            $this->context->clock->run($moment, function () use ($user) {
                $temporary = $this->temporaryPasswords[$user->id_usuario];
                $this->login($user, $temporary, function ($token) use ($user, $temporary) {
                    $this->auth->changePassword($user, $temporary, $this->context->password, $token);
                });
            });
        }

        foreach ($this->context->accounts as $key => $user) {
            $this->context->accounts[$key] = $user->fresh();
        }
    }

    /** @var array<string, string> contraseña temporal por id de usuario, solo en memoria */
    private array $temporaryPasswords = [];

    /** @var array<string, Carbon> */
    private array $registeredAt = [];

    public function login(User $user, string $password, ?callable $whileOpen = null, bool $phone = false): void
    {
        $session = $this->auth->iniciarSesion(
            (string) $user->cod_sis,
            $password,
            '10.20.' . $this->context->pool->int(1, 254) . '.' . $this->context->pool->int(2, 254),
            $phone ? self::PHONE_BROWSER : self::BROWSER
        );
        $token = PersonalAccessToken::findToken($session['token']);

        if ($whileOpen !== null) {
            $whileOpen($token);
        }

        $this->auth->cerrarSesion($token);
    }

    private function register(array $person, string $code, ?string $role, string $actor, Carbon $moment): User
    {
        $temporary = $this->temporaryPassword();
        $user = $this->context->clock->run($moment, function () use ($person, $code, $role, $actor, $temporary) {
            return $this->users->registrar($person + [
                'cod_sis' => $code,
                'correo' => $this->context->pool->email($person),
                'contrasenia_temporal' => $temporary,
                'id_rol' => $role === null ? null : $this->roleId($role),
            ], $actor);
        });
        $this->temporaryPasswords[$user->id_usuario] = $temporary;
        $this->registeredAt[$user->id_usuario] = $moment;

        return $user;
    }

    private function temporaryPassword(): string
    {
        return 'Temporal-' . $this->context->pool->int(100000, 999999);
    }

    private function roleId(string $name): int
    {
        return (int) Role::query()->where('nombre_rol', $name)->value('id_rol');
    }
}
