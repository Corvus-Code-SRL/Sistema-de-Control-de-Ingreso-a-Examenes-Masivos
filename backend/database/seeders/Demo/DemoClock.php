<?php

namespace Database\Seeders\Demo;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Reloj del poblado demo: corre cada paso con la hora simulada (Carbon::setTestNow) y después corrige las
 * columnas que fecha la base (DemoTimestampFixer).
 */
final class DemoClock
{
    private DemoTimestampFixer $fixer;
    private Carbon $realNow;

    public function __construct(DemoTimestampFixer $fixer)
    {
        $this->fixer = $fixer;
        $this->realNow = Carbon::now($this->timezone());
    }

    public function timezone(): string
    {
        return (string) config('sciem.zona_horaria');
    }

    /** La hora real al empezar el poblado; todas las fechas demo son relativas a ella. */
    public function today(): Carbon
    {
        return $this->realNow->copy();
    }

    public function at(string $localDateTime): Carbon
    {
        return Carbon::parse($localDateTime, $this->timezone());
    }

    /**
     * @template T
     * @param callable(): T $step
     * @return T
     */
    public function run(Carbon $moment, callable $step)
    {
        $mark = $this->fixer->mark();
        $moment = $moment->copy()->setTimezone($this->timezone());
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);

        try {
            return $step();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();

            // Pasos de hoy en adelante ya quedan con la hora real; no se adelantan.
            if ($moment->lessThan(Carbon::now($this->timezone())->subMinute())) {
                $this->fixer->fix($mark, $moment);
            }
        }
    }
}
