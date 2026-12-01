<?php

namespace App\Console\Commands;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Console\Command;

/** Crea los periodos semestrales del año actual y el siguiente. */
class AutomateAcademicPeriodsCommand extends Command
{
    protected $signature = 'sciem:automatizar-periodos';

    protected $description = 'Crea los periodos 1 y 2 del año actual y el siguiente';

    public function handle(AcademicPeriodAutomationService $automation): int
    {
        $result = $automation->run();
        $this->info('Periodos nuevos: '.$result['creados'].'. Vigente: '.$result['vigente'].'.');

        return self::SUCCESS;
    }
}
