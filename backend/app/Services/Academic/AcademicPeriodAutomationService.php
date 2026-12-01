<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use App\Services\Security\AuditLogService;
use App\Support\SystemActor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Crea los cuatro períodos académicos y activa el que corresponde a la fecha actual. */
class AcademicPeriodAutomationService
{
    private AuditLogService $auditLog;
    private SystemActor $systemActor;

    public function __construct(AuditLogService $auditLog, SystemActor $systemActor)
    {
        $this->auditLog = $auditLog;
        $this->systemActor = $systemActor;
    }

    /** @return array{creados: int, vigente: string} */
    public function run(): array
    {
        return DB::transaction(function (): array {
            $actorId = $this->systemActor->id();

            if ($actorId === null || ! DB::table('usuario')->where('id_usuario', $actorId)->exists()) {
                throw new LogicException('La automatización de períodos necesita la cuenta de sistema.');
            }

            $today = Carbon::now(config('sciem.zona_horaria', 'America/La_Paz'));
            $yearNumber = (int) $today->format('Y');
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
                    [$startDate, $endDate] = $this->datesForPeriod($year, $types[$code]);
                    $period = Period::query()->firstOrCreate(
                        [
                            'id_gestion' => $academicYear->id_gestion,
                            'id_periodo' => $types[$code]->id_periodo,
                        ],
                        [
                            'fecha_inicio' => $startDate,
                            'fecha_fin' => $endDate,
                            'vigente' => false,
                            'estado' => 'ACTIVO',
                        ]
                    );

                    if ($period->wasRecentlyCreated) {
                        $created++;
                        $this->auditLog->registrar(
                            'CREAR',
                            'gestion_periodo',
                            null,
                            $this->periodData($period) + ['origen' => 'AUTOMATIZACION'],
                            $actorId
                        );
                    } else {
                        $this->fillMissingDates($period, $startDate, $endDate, $actorId);
                    }
                }
            }

            [$activeCode, $activeYear] = $this->periodForDate($today, $years, $types);
            $target = Period::query()
                ->where('id_gestion', $years[$activeYear]->id_gestion)
                ->where('id_periodo', $types[$activeCode]->id_periodo)
                ->first();

            if ($target === null) {
                throw new LogicException('No se pudo preparar el periodo que debe quedar vigente.');
            }

            $currentPeriods = Period::query()
                ->where('vigente', true)
                ->where('id_gestion_periodo', '<>', $target->id_gestion_periodo)
                ->get();

            foreach ($currentPeriods as $currentPeriod) {
                $before = $this->periodData($currentPeriod);
                $currentPeriod->forceFill(['vigente' => false])->save();
                $this->auditLog->registrar(
                    'MODIFICAR',
                    'gestion_periodo',
                    $before + ['motivo' => 'PERIODO_DEJA_DE_ESTAR_VIGENTE'],
                    $this->periodData($currentPeriod) + ['motivo' => 'AUTOMATIZACION'],
                    $actorId
                );
            }

            if (! $target->vigente) {
                $before = $this->periodData($target);
                $target->forceFill(['vigente' => true])->save();
                $this->auditLog->registrar(
                    'MODIFICAR',
                    'gestion_periodo',
                    $before + ['motivo' => 'PERIODO_NO_VIGENTE'],
                    $this->periodData($target) + ['motivo' => 'AUTOMATIZACION'],
                    $actorId
                );
            }

            return [
                'creados' => $created,
                'vigente' => sprintf('%d/%d', $activeCode, $activeYear),
            ];
        });
    }

    /**
     * Determina la vigencia a partir de las fechas guardadas, respetando ajustes de calendario.
     *
     * @param  array<int, AcademicYear>  $years
     * @param  \Illuminate\Database\Eloquent\Collection<int, PeriodType>  $types
     * @return array{int, int}
     */
    private function periodForDate(Carbon $date, array $years, $types): array
    {
        $dateValue = $date->toDateString();
        $matches = [];

        foreach ($years as $year => $academicYear) {
            foreach ([1, 2, 3, 4] as $code) {
                $period = Period::query()
                    ->where('id_gestion', $academicYear->id_gestion)
                    ->where('id_periodo', $types[$code]->id_periodo)
                    ->first();

                if ($period === null || $period->fecha_inicio === null || $period->fecha_fin === null) {
                    continue;
                }

                if ($period->fecha_inicio <= $dateValue && $period->fecha_fin >= $dateValue) {
                    $duration = Carbon::parse($period->fecha_inicio)
                        ->diffInDays(Carbon::parse($period->fecha_fin));
                    $matches[] = ['code' => $code, 'year' => (int) $year, 'duration' => $duration];
                }
            }
        }

        if ($matches !== []) {
            usort($matches, function (array $left, array $right): int {
                return $left['duration'] <=> $right['duration'];
            });

            return [$matches[0]['code'], $matches[0]['year']];
        }

        if ($date->format('m-d') <= '01-11') {
            return [2, (int) $date->format('Y') - 1];
        }

        throw new LogicException('Ninguna plantilla de período cubre la fecha actual.');
    }

    /** @return array{string, string} */
    private function datesForPeriod(int $year, PeriodType $type): array
    {
        $values = [$type->mes_inicio, $type->dia_inicio, $type->mes_fin, $type->dia_fin];

        if (in_array(null, $values, true)) {
            throw new LogicException("El periodo {$type->codigo} no tiene fechas plantilla configuradas.");
        }

        [$startMonth, $startDay, $endMonth, $endDay] = array_map('intval', $values);

        if (! checkdate($startMonth, $startDay, $year) || ! checkdate($endMonth, $endDay, $year)) {
            throw new LogicException("El periodo {$type->codigo} tiene fechas plantilla inválidas.");
        }

        $startDayOfYear = sprintf('%02d-%02d', $startMonth, $startDay);
        $endDayOfYear = sprintf('%02d-%02d', $endMonth, $endDay);
        $endYear = $endDayOfYear < $startDayOfYear ? $year + 1 : $year;

        return [
            sprintf('%04d-%02d-%02d', $year, $startMonth, $startDay),
            sprintf('%04d-%02d-%02d', $endYear, $endMonth, $endDay),
        ];
    }

    private function fillMissingDates(Period $period, string $startDate, string $endDate, string $actorId): void
    {
        $changes = [];
        $before = $this->periodData($period);

        if ($period->fecha_inicio === null) {
            $changes['fecha_inicio'] = $startDate;
        }

        if ($period->fecha_fin === null) {
            $changes['fecha_fin'] = $endDate;
        }

        if ($changes === []) {
            return;
        }

        $period->forceFill($changes)->save();
        $this->auditLog->registrar(
            'MODIFICAR',
            'gestion_periodo',
            $before + ['motivo' => 'COMPLETAR_FECHAS_FALTANTES'],
            $this->periodData($period) + ['motivo' => 'AUTOMATIZACION'],
            $actorId
        );
    }

    /** @return array<string, mixed> */
    private function periodData(Period $period): array
    {
        return [
            'id_gestion_periodo' => $period->id_gestion_periodo,
            'id_gestion' => $period->id_gestion,
            'id_periodo' => $period->id_periodo,
            'fecha_inicio' => $period->fecha_inicio,
            'fecha_fin' => $period->fecha_fin,
            'vigente' => $period->vigente,
        ];
    }
}
