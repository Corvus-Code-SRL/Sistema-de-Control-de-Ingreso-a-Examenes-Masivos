<?php

namespace Database\Seeders;

use App\Services\Academic\AcademicPeriodAutomationService;
use Illuminate\Database\Seeder;

/**
 * Deja los períodos 1 a 4 del año anterior, actual y siguiente y, solo si ninguno está vigente, activa el de hoy.
 * Nunca cambia un período vigente existente; se puede repetir en cada despliegue.
 */
class AcademicPeriodSeeder extends Seeder
{
    public function run()
    {
        app(AcademicPeriodAutomationService::class)->bootstrap();
    }
}
