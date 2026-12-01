<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Crea la gestión y los períodos iniciales cuando se prepara una base nueva. */
class AcademicPeriodSeeder extends Seeder
{
    public function run()
    {
        DB::transaction(function (): void {
            $now = Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'));
            $yearNumber = (int) $now->format('Y');
            $year = AcademicYear::query()->firstOrCreate(
                ['anio' => $yearNumber],
                ['estado' => 'ACTIVO']
            );

            foreach (PeriodType::query()->get() as $type) {
                $dates = $this->semesterDates((int) $type->codigo, $yearNumber);
                Period::query()->firstOrCreate(
                    [
                        'id_gestion' => $year->id_gestion,
                        'id_periodo' => $type->id_periodo,
                    ],
                    [
                        'fecha_inicio' => $dates['fecha_inicio'],
                        'fecha_fin' => $dates['fecha_fin'],
                        'vigente' => false,
                        'estado' => 'ACTIVO',
                    ]
                );
            }

            if (! Period::query()->current()->exists()) {
                $currentCode = (int) $now->format('n') <= 6 ? 1 : 2;
                $currentType = PeriodType::query()->where('codigo', $currentCode)->first();

                if ($currentType !== null) {
                    Period::query()
                        ->where('id_gestion', $year->id_gestion)
                        ->where('id_periodo', $currentType->id_periodo)
                        ->update(['vigente' => true]);
                }
            }
        });
    }

    /** @return array{fecha_inicio: ?string, fecha_fin: ?string} */
    private function semesterDates(int $code, int $year): array
    {
        if ($code === 1) {
            return ['fecha_inicio' => "{$year}-01-01", 'fecha_fin' => "{$year}-06-30"];
        }

        if ($code === 2) {
            return ['fecha_inicio' => "{$year}-07-01", 'fecha_fin' => "{$year}-12-31"];
        }

        return ['fecha_inicio' => null, 'fecha_fin' => null];
    }
}
