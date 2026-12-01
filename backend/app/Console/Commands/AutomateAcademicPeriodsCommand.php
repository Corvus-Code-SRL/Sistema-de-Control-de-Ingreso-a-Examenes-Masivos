<?php

namespace App\Console\Commands;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Console\Command;

/** Crea los períodos anuales y activa el que corresponde a la fecha. */
class AutomateAcademicPeriodsCommand extends Command
{
    protected $signature = 'sciem:automatizar-periodos';

    protected $description = 'Crea los períodos 1, 2, 3 y 4 y actualiza su vigencia';

    public function handle(AcademicPeriodAutomationService $automation): int
    {
        $result = $automation->run();
        $this->info('Periodos nuevos: '.$result['creados'].'. Vigente: '.$result['vigente'].'.');

        return self::SUCCESS;
    }
}
