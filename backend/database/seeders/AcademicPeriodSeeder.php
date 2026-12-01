<?php

namespace Database\Seeders;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Database\Seeder;

/** Crea los periodos del año anterior, actual y siguiente durante la inicialización. */
class AcademicPeriodSeeder extends Seeder
{
    public function run()
    {
        if (config('sciem.periodo_automatico')) {
            app(AcademicPeriodAutomationService::class)->run();
        }
    }
}
