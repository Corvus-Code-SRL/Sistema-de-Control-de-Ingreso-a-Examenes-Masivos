<?php

namespace App\Console\Commands;

use App\Models\Exam;
use Carbon\Carbon;
use Database\Seeders\Demo\DemoDataSeeder;
use Database\Seeders\Demo\DemoProfile;
use Database\Seeders\Demo\DemoTodaySeeder;
use Database\Seeders\Support\LocalDatabaseGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Poblado demo realista para las capturas del manual de usuario (solo bases locales). Todo pasa por los
 * Services reales; ver database/seeders/Demo/DemoDataSeeder.php. No forma parte de DatabaseSeeder.
 */
class SeedDemoDataCommand extends Command
{
    private const ALLOWED_ENVIRONMENTS = ['local', 'development'];

    protected $signature = 'sciem:poblar-demo
        {--perfil=mediano : pequeño, mediano o grande}
        {--semilla=2026 : semilla de los generadores; la misma semilla da los mismos nombres y códigos}
        {--solo-hoy : borra y vuelve a crear solo los exámenes de hoy y los enlaces de registro demo}
        {--desde-ahora : como --solo-hoy, con horarios cortos desde la hora actual (capturas de noche, hasta 22:20)}';

    protected $description = 'Carga datos demo realistas de la UMSS en la base local (manual de usuario)';

    public function handle(): int
    {
        try {
            $password = $this->assertAllowed();
            // El planificador real cierra a la hora real los exámenes pasados que el poblado está recorriendo.
            $this->warn('Con el planificador detenido (docker stop sciem-scheduler-1); al terminar, docker start.');
            $profile = new DemoProfile((string) $this->option('perfil'));
            $seeder = new DemoDataSeeder($profile, (int) $this->option('semilla'), $password, $this->output);

            $this->onlyToday() ? $seeder->runToday((bool) $this->option('desde-ahora')) : $seeder->run();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            if ($exception instanceof ValidationException) {
                $this->line(json_encode($exception->errors(), JSON_UNESCAPED_UNICODE));
            }

            foreach (array_slice($exception->getTrace(), 0, 12) as $frame) {
                if (str_contains($frame['file'] ?? '', 'seeders/Demo')) {
                    $this->line('  en ' . basename($frame['file']) . ':' . $frame['line']);
                }
            }

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function assertAllowed(): string
    {
        LocalDatabaseGuard::assertLocal(static::class);

        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            throw new RuntimeException(
                'El poblado demo solo corre con APP_ENV local o development; el entorno es «'
                . app()->environment() . '».'
            );
        }

        if (strtolower((string) DB::selectOne('select current_database() as name')->name) === 'sciem_test') {
            throw new RuntimeException('No se permite poblar sciem_test.');
        }

        $now = Carbon::now((string) config('sciem.zona_horaria'));

        // Se comprueba antes de escribir nada: el paso de hoy lo exige y el poblado completo tarda minutos.
        if ($this->option('desde-ahora')) {
            DemoTodaySeeder::assertWithinHours($now, true);
        } elseif ($now->hour < 8 || $now->hour >= 18) {
            throw new RuntimeException('Corra el poblado entre las 08:00 y las 18:00 (hora de La Paz): los exámenes '
                . 'de hoy se arman alrededor de la hora real. No se escribió nada.');
        }

        $hasExams = Exam::query()->exists();

        if (! $this->onlyToday() && $hasExams) {
            throw new RuntimeException(
                'La base ya tiene exámenes. Recree la base local vacía (docs/database/migracion-base.md), '
                . 'corra los seeders base y vuelva a intentarlo. No se escribió nada.'
            );
        }

        if ($this->onlyToday() && ! $hasExams) {
            throw new RuntimeException(
                '--solo-hoy y --desde-ahora necesitan una base ya poblada con sciem:poblar-demo.'
            );
        }

        $password = (string) env('SCIEM_DEMO_PASSWORD', '');

        if (strlen($password) < 8) {
            throw new RuntimeException(
                'Defina SCIEM_DEMO_PASSWORD (8 caracteres o más) en el .env local antes de poblar.'
            );
        }

        return $password;
    }

    private function onlyToday(): bool
    {
        return $this->option('solo-hoy') || $this->option('desde-ahora');
    }
}
