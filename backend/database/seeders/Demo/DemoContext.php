<?php

namespace Database\Seeders\Demo;

use App\Models\Period;
use App\Models\User;
use Carbon\Carbon;

/**
 * Estado compartido entre los pasos del poblado demo: perfil, generadores, reloj y lo que cada paso deja creado
 * para los siguientes (cuentas, ambientes, grupos y estudiantes).
 */
final class DemoContext
{
    public DemoProfile $profile;
    public DemoIdentityPool $pool;
    public DemoClock $clock;
    public string $password;
    public Period $currentPeriod;

    /** @var array<string, User> cuentas demo con nombre fijo (admin, docente, auxiliar…) */
    public array $accounts = [];

    /** @var array<int, User> docentes de relleno, sin las cuentas demo */
    public array $teachers = [];

    /** @var array<int, User> auxiliares de relleno, sin las cuentas demo */
    public array $assistants = [];

    /** @var array<string, array<int, int>> ids de ambiente por código de facultad */
    public array $rooms = [];

    /** @var array<int, int> capacidad por id de ambiente */
    public array $capacity = [];

    /**
     * @var array<int, array{teacher: string, career: int, subject: int, faculty: string, careers: array<int, int>,
     *     students: array<int, int>, roster: bool}>
     */
    public array $groups = [];

    /** @var array<int, array{cod_sis: string, career: int}> por id de estudiante */
    public array $students = [];

    /** @var array<string, array<int, string>> credenciales para mostrar al final: rol => [código, contraseña] */
    public array $credentials = [];

    /** @var array<int, string> avisos para el resumen final (casos que no se pudieron armar) */
    public array $notes = [];

    public function __construct(DemoProfile $profile, int $seed, string $password, DemoClock $clock)
    {
        $this->profile = $profile;
        $this->pool = new DemoIdentityPool($seed);
        $this->password = $password;
        $this->clock = $clock;
        $this->currentPeriod = Period::query()->current()->firstOrFail();
    }

    public function account(string $key): User
    {
        return $this->accounts[$key];
    }

    public function today(): Carbon
    {
        return $this->clock->today();
    }

    /** Un día relativo a hoy, a una hora local dada («-20 days», «09:30»). */
    public function day(string $relative, string $time): Carbon
    {
        return $this->clock->at($this->today()->modify($relative)->format('Y-m-d') . ' ' . $time);
    }
}
