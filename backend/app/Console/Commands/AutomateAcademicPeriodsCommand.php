<?php

namespace App\Console\Commands;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Console\Command;

/** Asegura los períodos 1 a 4 y reemplaza el vigente solo cuando ya terminó su fecha de fin. */
class AutomateAcademicPeriodsCommand extends Command
{
    protected $signature = 'sciem:automatizar-periodos';

    protected $description = 'Crea los períodos 1, 2, 3 y 4 y cambia el vigente cuando termina su fecha de fin';

    public function handle(AcademicPeriodAutomationService $automation): int
    {
        $result = $automation->advance();
        $this->info(sprintf(
            'Periodos nuevos: %d. Vigente: %s. %s.',
            $result['creados'],
            $result['vigente'] ?? 'ninguno',
            $result['cambio'] ? 'Se cambió el vigente' : 'El vigente no cambió'
        ));

        return self::SUCCESS;
    }
}
