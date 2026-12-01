<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Crea los cuatro períodos académicos y activa el que corresponde a la fecha actual. */
class AcademicPeriodAutomationService
{
    /** @return array{creados: int, vigente: string} */
    public function run(): array
    {
        return DB::transaction(function (): array {
            $today = Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'));
            $yearNumber = (int) $today->format('Y');
            $activeYear = $yearNumber;
            $activeCode = $this->periodForDate($today, $activeYear);
            $types = PeriodType::query()->whereIn('codigo', [1, 2, 3, 4])->get()->keyBy('codigo');

            if ($types->count() !== 4) {
                throw new LogicException('El catálogo debe incluir los periodos 1, 2, 3 y 4.');
            }

            $created = 0;
            $years = [];

            foreach ([$yearNumber - 1, $yearNumber, $yearNumber + 1] as $year) {
                $academicYear = AcademicYear::query()->firstOrCreate(
                    ['anio' => $year],
                    ['estado' => 'ACTIVO']
                );
                $years[$year] = $academicYear;

                foreach ([1, 2, 3, 4] as $code) {
                    $period = Period::query()->firstOrCreate(
                        [
                            'id_gestion' => $academicYear->id_gestion,
                            'id_periodo' => $types[$code]->id_periodo,
                        ],
                        ['vigente' => false, 'estado' => 'ACTIVO']
                    );

                    [$startDate, $endDate] = $this->datesForPeriod($year, $code);
                    if ($period->fecha_inicio !== $startDate || $period->fecha_fin !== $endDate) {
                        $period->forceFill([
                            'fecha_inicio' => $startDate,
                            'fecha_fin' => $endDate,
                        ])->save();
                    }

                    if ($period->wasRecentlyCreated) {
                        $created++;
                    }
                }
            }

            $target = Period::query()
                ->where('id_gestion', $years[$activeYear]->id_gestion)
                ->where('id_periodo', $types[$activeCode]->id_periodo)
                ->first();

            if ($target === null) {
                throw new LogicException('No se pudo preparar el periodo que debe quedar vigente.');
            }

            Period::query()
                ->where('vigente', true)
                ->where('id_gestion_periodo', '<>', $target->id_gestion_periodo)
                ->update(['vigente' => false]);

            if (! $target->vigente) {
                $target->forceFill(['vigente' => true])->save();
            }

            return [
                'creados' => $created,
                'vigente' => sprintf('%d/%d', $activeCode, $activeYear),
            ];
        });
    }

    /** Determina el período activo. Los días 1–11 de enero conservan el período 2 anterior. */
    private function periodForDate(Carbon $date, int &$year): int
    {
        $monthDay = $date->format('m-d');

        if ($monthDay < '01-12') {
            $year--;

            return 2;
        }

        if ($monthDay < '02-20') {
            return 3;
        }

        if ($monthDay < '07-08') {
            return 1;
        }

        if ($monthDay < '08-08') {
            return 4;
        }

        return 2;
    }

    /** @return array{string, string} */
    private function datesForPeriod(int $year, int $code): array
    {
        $ranges = [
            1 => ['02-20', '07-07'],
            2 => ['08-08', '12-31'],
            3 => ['01-12', '02-19'],
            4 => ['07-08', '08-07'],
        ];

        return [
            sprintf('%d-%s', $year, $ranges[$code][0]),
            sprintf('%d-%s', $year, $ranges[$code][1]),
        ];
    }
}
