<?php

namespace App\Console;

use App\Jobs\FinalizeExpiredExamsJob;
use App\Jobs\OpenEntryControlJob;
use App\Services\Academic\IdentityLinkDispatchService;
use App\Services\Exams\ExamLifecycleService;
use App\Services\RiskCenter\Academic\RectificationExpiryService;
use App\Services\Security\SessionRegistry;
use App\Services\Security\TemporaryAssistantExpiryService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // La apertura corre cada minuto sin depender de un trabajador de cola.
        $schedule->call(function (): void {
            app()->call([app(OpenEntryControlJob::class), 'handle']);
        })->name('open-entry-control')->everyMinute()->withoutOverlapping(2);

        // El inicio programado no espera a que termine la apertura del control.
        $schedule->call(function (): void {
            app(ExamLifecycleService::class)->startExpired();
        })->name('start-expired-exams')->everyMinute()->withoutOverlapping(2);

        $schedule->call(function (): void {
            app(FinalizeExpiredExamsJob::class)->handle(app(ExamLifecycleService::class));
        })->name('finalize-expired-exams')->everyMinute()->withoutOverlapping(2);

        // HU-062: las solicitudes de rectificación sin respuesta pasan a VENCIDAS. No anula registros ni escribe
        // bitácora; las lecturas ya tratan como vencida a toda pendiente pasada de fecha, así que la frecuencia
        // no es crítica.
        $schedule->call(function (): void {
            app(RectificationExpiryService::class)->expireDue();
        })->name('expire-rectification-requests')->hourly()->withoutOverlapping(10);

        // HU-070: envía por lotes los enlaces de registro de identidad en cola (tope por minuto y por día).
        $schedule->call(function (): void {
            app(IdentityLinkDispatchService::class)->dispatchBatch();
        })->name('send-identity-links')->everyMinute()->withoutOverlapping(5);

        // HU-067: las cuentas de auxiliares temporales vencen al terminar el día del examen. El acceso ya se rechaza
        // por la fecha (login y middleware); la tarea solo las deja cerradas y con su constancia en la bitácora.
        $schedule->call(function (): void {
            app(TemporaryAssistantExpiryService::class)->expireDue();
        })->name('expire-temporary-assistants')->everyMinute()->withoutOverlapping(2);

        // RNF-07: cierra como EXPIRADA las sesiones con el token vencido y borra esos tokens.
        $schedule->call(function (): void {
            app(SessionRegistry::class)->closeExpired();
        })->name('close-expired-sessions')->hourly()->withoutOverlapping(10);

        // RNF-20: crea los periodos semestrales cuando se habilita la opción automática.
        if (config('sciem.periodo_automatico')) {
            $schedule->command('sciem:automatizar-periodos')
                ->name('automate-academic-periods')
                ->dailyAt('00:05')
                ->timezone((string) config('sciem.zona_horaria', 'America/La_Paz'))
                ->withoutOverlapping(10);
        }

        // Respaldo diario de la base: solo donde se encendió SCIEM_RESPALDO_DIARIO.
        if (config('sciem.respaldo.diario')) {
            $schedule->command('sciem:respaldar')
                ->name('respaldo-diario')
                ->dailyAt((string) config('sciem.respaldo.hora', '03:15'))
                ->timezone((string) config('sciem.zona_horaria', 'America/La_Paz'))
                ->withoutOverlapping(120);
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
