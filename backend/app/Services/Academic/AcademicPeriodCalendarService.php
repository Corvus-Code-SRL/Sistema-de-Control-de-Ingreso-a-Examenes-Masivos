<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use App\Services\Security\AuditLogService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * Mantiene los períodos 1, 2, 3 y 4 de la gestión anterior, actual y siguiente, con las fechas de su plantilla
 * (columnas mes_inicio, dia_inicio, mes_fin y dia_fin de `periodo`), y decide cuál corresponde a una fecha.
 *
 * El período 0 (Anual) se queda fuera: puede solaparse con los demás y no se crea nunca desde aquí.
 */
class AcademicPeriodCalendarService
{
    /** Códigos de período que administra el sistema. */
    public const SUPPORTED_CODES = [1, 2, 3, 4];

    /** Gestiones que se preparan antes y después de la actual. */
    private const YEARS_BEFORE = 1;

    private const YEARS_AFTER = 1;

    private AuditLogService $auditLog;

    public function __construct(AuditLogService $auditLog)
    {
        $this->auditLog = $auditLog;
    }

    /**
     * Crea los períodos que falten, completa las fechas vacías sin tocar las ajustadas a mano y audita cada
     * cambio con la cuenta de sistema. Se puede repetir sin duplicar nada.
     *
     * @return int Cantidad de períodos creados.
     */
    public function ensurePeriods(Carbon $today, string $actorId): int
    {
        $types = $this->supportedTypes();
        $baseYear = (int) $today->format('Y');
        $created = 0;

        for ($year = $baseYear - self::YEARS_BEFORE; $year <= $baseYear + self::YEARS_AFTER; $year++) {
            $academicYear = AcademicYear::query()->firstOrCreate(['anio' => $year], ['estado' => 'ACTIVO']);

            foreach (self::SUPPORTED_CODES as $code) {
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
                        $this->auditData($period) + ['origen' => 'AUTOMATIZACION'],
                        $actorId
                    );

                    continue;
                }

                $this->fillMissingDates($period, $startDate, $endDate, $actorId);
            }
        }

        return $created;
    }

    /**
     * Período que corresponde a la fecha, según las fechas guardadas (respeta los ajustes de calendario).
     * Si la fecha cae entre dos períodos (receso), es el último que ya terminó. Nulo si no hay ninguno.
     */
    public function periodFor(Carbon $today): ?Period
    {
        $date = $today->toDateString();

        $covering = $this->datedSupportedPeriods()
            ->where('gestion_periodo.fecha_inicio', '<=', $date)
            ->where('gestion_periodo.fecha_fin', '>=', $date)
            ->orderByRaw('(gestion_periodo.fecha_fin - gestion_periodo.fecha_inicio) asc')
            ->orderByDesc('gestion_periodo.fecha_inicio')
            ->first();

        if ($covering !== null) {
            return $covering;
        }

        return $this->datedSupportedPeriods()
            ->where('gestion_periodo.fecha_fin', '<', $date)
            ->orderByDesc('gestion_periodo.fecha_fin')
            ->first();
    }

    /**
     * Datos de un período para la bitácora.
     *
     * @return array<string, string|int|bool|null>
     */
    public function auditData(Period $period): array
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

    /** Períodos habilitados, de un código soportado y con fechas completas. */
    private function datedSupportedPeriods(): Builder
    {
        return Period::query()
            ->join('periodo', 'periodo.id_periodo', '=', 'gestion_periodo.id_periodo')
            ->whereIn('periodo.codigo', self::SUPPORTED_CODES)
            ->where('gestion_periodo.estado', 'ACTIVO')
            ->whereNotNull('gestion_periodo.fecha_inicio')
            ->whereNotNull('gestion_periodo.fecha_fin')
            ->select('gestion_periodo.*');
    }

    /** @return Collection<int, PeriodType> Tipos soportados, indexados por código. */
    private function supportedTypes(): Collection
    {
        $types = PeriodType::query()->whereIn('codigo', self::SUPPORTED_CODES)->get()->keyBy('codigo');

        if ($types->count() !== count(self::SUPPORTED_CODES)) {
            throw new LogicException('El catálogo debe incluir los periodos 1, 2, 3 y 4.');
        }

        return $types;
    }

    /** @return array{string, string} Fecha de inicio y de fin del período en la gestión dada. */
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

        if ($period->fecha_inicio === null) {
            $changes['fecha_inicio'] = $startDate;
        }

        if ($period->fecha_fin === null) {
            $changes['fecha_fin'] = $endDate;
        }

        if ($changes === []) {
            return;
        }

        $before = $this->auditData($period);
        $period->forceFill($changes)->save();
        $this->auditLog->registrar(
            'MODIFICAR',
            'gestion_periodo',
            $before + ['motivo' => 'COMPLETAR_FECHAS_FALTANTES'],
            $this->auditData($period) + ['motivo' => 'AUTOMATIZACION'],
            $actorId
        );
    }
}
