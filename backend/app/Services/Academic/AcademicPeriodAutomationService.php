<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Crea los dos semestres y activa el que corresponde al mes actual. */
class AcademicPeriodAutomationService
{
    /** @return array{creados: int, vigente: string} */
    public function run(): array
    {
        return DB::transaction(function (): array {
            $today = Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'));
            $yearNumber = (int) $today->format('Y');
            $activeCode = (int) $today->format('n') >= 7 ? 2 : 1;
            $types = PeriodType::query()->whereIn('codigo', [1, 2])->get()->keyBy('codigo');

            if ($types->count() !== 2) {
                throw new LogicException('El catálogo debe incluir los periodos 1 y 2.');
            }

            $created = 0;
            $years = [];

            foreach ([$yearNumber, $yearNumber + 1] as $year) {
                $academicYear = AcademicYear::query()->firstOrCreate(
                    ['anio' => $year],
                    ['estado' => 'ACTIVO']
                );
                $years[$year] = $academicYear;

                foreach ([1, 2] as $code) {
                    $period = Period::query()->firstOrCreate(
                        [
                            'id_gestion' => $academicYear->id_gestion,
                            'id_periodo' => $types[$code]->id_periodo,
                        ],
                        ['vigente' => false, 'estado' => 'ACTIVO']
                    );

                    if ($period->wasRecentlyCreated) {
                        $created++;
                    }
                }
            }

            $target = Period::query()
                ->where('id_gestion', $years[$yearNumber]->id_gestion)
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
                'vigente' => sprintf('%d/%d', $activeCode, $yearNumber),
            ];
        });
    }
}
