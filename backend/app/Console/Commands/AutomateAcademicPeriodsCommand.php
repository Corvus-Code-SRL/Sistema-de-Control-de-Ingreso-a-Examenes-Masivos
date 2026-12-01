<?php

namespace App\Console\Commands;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Console\Command;

/** Prepara la siguiente gestión y actualiza el período vigente según sus fechas. */
class AutomateAcademicPeriodsCommand extends Command
{
    protected $signature = 'sciem:automatizar-periodos';

    protected $description = 'Prepara la siguiente gestión y activa el período académico correspondiente';

    public function handle(AcademicPeriodAutomationService $automation): int
    {
        $automation->run();
        $this->info('Automatización de períodos ejecutada.');

        return self::SUCCESS;
    }
}
