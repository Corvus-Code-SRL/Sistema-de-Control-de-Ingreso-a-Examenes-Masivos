<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Period;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Prepara la gestión siguiente y activa el período definido por el calendario. */
class AcademicPeriodAutomationService
{
    public function run(): void
    {
        $this->prepareNextYear();
        $this->activatePeriodForToday();
    }

    private function prepareNextYear(): void
    {
        DB::transaction(function (): void {
            $currentYearNumber = (int) Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'))->format('Y');
            if ($currentYearNumber >= 2100) {
                return;
            }

            $periodTypes = DB::table('periodo')->orderBy('codigo')->get(['id_periodo']);

            $currentYear = AcademicYear::query()->firstOrCreate(
                ['anio' => $currentYearNumber],
                ['estado' => 'ACTIVO']
            );
            $nextYearNumber = $currentYearNumber + 1;
            $nextYear = AcademicYear::query()->firstOrCreate(
                ['anio' => $nextYearNumber],
                ['estado' => 'ACTIVO']
            );

            foreach ($periodTypes as $periodType) {
                Period::query()->firstOrCreate(
                    [
                        'id_gestion' => $currentYear->id_gestion,
                        'id_periodo' => $periodType->id_periodo,
                    ],
                    ['vigente' => false, 'estado' => 'ACTIVO']
                );
            }

            $sourcePeriods = Period::query()
                ->where('id_gestion', $currentYear->id_gestion)
                ->with('offerings')
                ->get();
            $sourceByType = $sourcePeriods->keyBy('id_periodo');

            foreach ($periodTypes as $periodType) {
                $sourcePeriod = $sourceByType->get($periodType->id_periodo);
                $attributes = [
                    'fecha_inicio' => null,
                    'fecha_fin' => null,
                    'vigente' => false,
                    'estado' => 'ACTIVO',
                ];

                if ($sourcePeriod !== null && $sourcePeriod->fecha_inicio !== null && $sourcePeriod->fecha_fin !== null) {
                    $attributes['fecha_inicio'] = Carbon::parse($sourcePeriod->fecha_inicio)->addYear()->toDateString();
                    $attributes['fecha_fin'] = Carbon::parse($sourcePeriod->fecha_fin)->addYear()->toDateString();
                }

                $newPeriod = Period::query()->firstOrCreate(
                    [
                        'id_gestion' => $nextYear->id_gestion,
                        'id_periodo' => $periodType->id_periodo,
                    ],
                    $attributes
                );

                if ($sourcePeriod !== null) {
                    foreach ($sourcePeriod->offerings as $offering) {
                        $newPeriod->offerings()->firstOrCreate(
                            [
                                'id_carrera' => $offering->id_carrera,
                                'id_materia' => $offering->id_materia,
                            ],
                            ['estado' => $offering->estado]
                        );
                    }
                }
            }
        });
    }

    private function activatePeriodForToday(): void
    {
        $today = Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'))->toDateString();

        DB::transaction(function () use ($today): void {
            $periods = Period::query()
                ->where('gestion_periodo.estado', 'ACTIVO')
                ->whereNotNull('gestion_periodo.fecha_inicio')
                ->whereNotNull('gestion_periodo.fecha_fin')
                ->whereDate('gestion_periodo.fecha_inicio', '<=', $today)
                ->whereDate('gestion_periodo.fecha_fin', '>=', $today)
                ->lockForUpdate()
                ->get();

            if ($periods->count() !== 1) {
                if ($periods->count() > 1) {
                    Log::error('Automatización de períodos detenida: hay períodos con fechas solapadas.', [
                        'fecha' => $today,
                        'ids_gestion_periodo' => $periods->pluck('id_gestion_periodo')->all(),
                    ]);
                }

                return;
            }

            $target = $periods->first();
            if ($target->vigente) {
                return;
            }

            Period::query()->where('vigente', true)->update(['vigente' => false]);
            $target->forceFill(['vigente' => true])->save();

            Log::info('Período académico vigente actualizado automáticamente.', [
                'id_gestion_periodo' => $target->id_gestion_periodo,
                'fecha' => $today,
            ]);
        });
    }
}
