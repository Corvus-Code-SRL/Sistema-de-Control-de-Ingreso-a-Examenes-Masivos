<?php

namespace Database\Seeders\Demo;

use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\File;

/**
 * Orquesta el poblado demo del manual de usuario (comando sciem:poblar-demo).
 *
 * Reglas:
 * - Todo pasa por los Services reales y por las tareas del scheduler llamadas a una hora simulada; la bitácora
 *   la escriben esos mismos Services.
 * - Escrituras directas, y solo sobre datos demo: las 12 columnas que fecha la base (DemoTimestampFixer), el
 *   correo institucional del estudiante (DemoGroupsSeeder) y el estado «Requiere revisión» de un enlace de
 *   registro (DemoIdentityLinksSeeder). --solo-hoy además borra los exámenes de hoy (DemoTodaySeeder).
 * - Sin transacción global: los Services escriben la instantánea del control de ingreso en Redis. El comando
 *   se niega a correr si ya hay exámenes, así que un fallo a mitad se repite desde una base recreada.
 */
final class DemoDataSeeder
{
    private DemoContext $context;
    private OutputStyle $output;

    public function __construct(DemoProfile $profile, int $seed, string $password, OutputStyle $output)
    {
        $this->context = new DemoContext($profile, $seed, $password, new DemoClock(new DemoTimestampFixer()));
        $this->output = $output;
    }

    public function run(): void
    {
        $accounts = new DemoAccountsSeeder($this->context);
        $this->step('Cuentas y roles', fn () => $accounts->run());
        $this->step('Ambientes y oferta de materias', fn () => (new DemoCatalogSeeder($this->context))->run());
        $groups = new DemoGroupsSeeder($this->context);
        $this->step('Grupos, nóminas y auxiliares fijos', fn () => $groups->run());
        $factory = new DemoExamFactory($this->context);
        $exams = new DemoExamsSeeder($this->context, $factory, $groups->fixedGroups);
        $this->step('Exámenes pasados, programados y cancelados', fn () => $exams->run());
        $this->step('Central de riesgo', function () use ($exams, $accounts) {
            (new DemoRiskCenterSeeder($this->context))->run($exams->approvedMain);
            $accounts->retireInactiveTeacher();
        });
        $today = new DemoTodaySeeder($this->context, $factory, $groups->fixedGroups);
        $this->step('Exámenes de hoy', fn () => $today->run());
        $links = new DemoIdentityLinksSeeder($this->context, $groups->fixedGroups['intro1']);
        $this->step('Enlaces de registro de identidad', fn () => $links->run());
        DemoContextStore::save($this->context, $groups->fixedGroups);

        $this->summary($today->windows);
    }

    /** --solo-hoy (o --desde-ahora, con horarios cortos): rehace los exámenes de hoy y los enlaces de registro con lo guardado por el poblado completo. */
    public function runToday(bool $fromNow = false): void
    {
        $fixedGroups = DemoContextStore::load($this->context);
        $today = new DemoTodaySeeder($this->context, new DemoExamFactory($this->context), $fixedGroups, $fromNow);
        $this->step('Exámenes de hoy (borrar y crear)', fn () => $today->rebuild());
        $links = new DemoIdentityLinksSeeder($this->context, $fixedGroups['intro1']);
        $this->step('Enlaces de registro de identidad', fn () => $links->rebuild());

        $this->summary($today->windows);
    }

    private function step(string $label, callable $work): void
    {
        $started = microtime(true);
        $this->output->write("  {$label}… ");
        $work();
        $this->output->writeln(sprintf('<info>listo</info> (%.1f s)', microtime(true) - $started));
    }

    /** @param array<string, string> $windows ventana de cada examen de hoy */
    private function summary(array $windows): void
    {
        $this->output->newLine();
        $this->output->writeln('<info>Poblado demo listo.</info> Perfil: ' . $this->context->profile->name);
        $rows = [];

        foreach ($this->context->accounts as $key => $user) {
            $rows[] = [$key, $user->cod_sis, trim($user->nombre . ' ' . $user->apellido_paterno)];
        }

        $this->output->table(['Cuenta', 'Código', 'Nombre'], $rows);
        $this->output->writeln('Contraseña de las cuentas demo: la de SCIEM_DEMO_PASSWORD en el .env local.');

        foreach ($this->context->credentials as $label => [$code, $password]) {
            $this->output->writeln("{$label}: {$code} / {$password}");
        }

        if ($this->context->credentials !== []) {
            $file = storage_path('app/demo/credenciales.txt');
            File::ensureDirectoryExists(dirname($file));
            File::put($file, implode("\n", array_map(
                fn ($label, $pair) => "{$label}: {$pair[0]} / {$pair[1]}",
                array_keys($this->context->credentials),
                $this->context->credentials
            )) . "\n");
        }

        foreach ($windows as $key => $window) {
            $this->output->writeln("Examen de hoy {$key}: {$window}");
        }

        foreach ($this->context->notes as $note) {
            $this->output->writeln('<comment>Aviso:</comment> ' . $note);
        }
    }
}
