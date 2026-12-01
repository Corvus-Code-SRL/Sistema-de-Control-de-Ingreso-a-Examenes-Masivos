<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Period;
use App\Models\PeriodType;
use App\Services\Academic\AcademicPeriodAutomationService;
use App\Support\SystemActor;
use Carbon\Carbon;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicPeriodAutomationServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_usa_plantilla_completa_fechas_faltantes_y_audita_sin_sobrescribir_ajustes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'America/La_Paz'));
        $this->seed(UserSeeder::class);

        $year = AcademicYear::query()->firstOrCreate(['anio' => 2026], ['estado' => 'ACTIVO']);
        $firstSemester = PeriodType::query()->where('codigo', 1)->firstOrFail();
        $secondSemester = PeriodType::query()->where('codigo', 2)->firstOrFail();

        Period::query()->create([
            'id_gestion' => $year->id_gestion,
            'id_periodo' => $firstSemester->id_periodo,
            'fecha_inicio' => '2026-02-25',
            'fecha_fin' => '2026-07-10',
            'vigente' => false,
            'estado' => 'ACTIVO',
        ]);
        Period::query()->create([
            'id_gestion' => $year->id_gestion,
            'id_periodo' => $secondSemester->id_periodo,
            'fecha_inicio' => '2026-08-10',
            'fecha_fin' => null,
            'vigente' => false,
            'estado' => 'ACTIVO',
        ]);

        $automation = app(AcademicPeriodAutomationService::class);
        $result = $automation->run();

        $this->assertSame(10, $result['creados']);
        $this->assertSame('3/2026', $result['vigente']);
        $this->assertSame('2026-02-25', $this->period(2026, 1)->fecha_inicio);
        $this->assertSame('2026-07-10', $this->period(2026, 1)->fecha_fin);
        $this->assertSame('2026-08-10', $this->period(2026, 2)->fecha_inicio);
        $this->assertSame('2026-12-31', $this->period(2026, 2)->fecha_fin);
        $this->assertSame('2026-01-12', $this->period(2026, 3)->fecha_inicio);
        $this->assertSame('2026-02-19', $this->period(2026, 3)->fecha_fin);
        $this->assertTrue($this->period(2026, 3)->vigente);

        $logs = AuditLog::query()->where('tabla_afectada', 'gestion_periodo')->get();
        $this->assertNotEmpty($logs);
        $this->assertSame(
            (string) app(SystemActor::class)->id(),
            $logs->first()->id_usuario
        );

        $logCount = $logs->count();
        $secondRun = $automation->run();

        $this->assertSame(0, $secondRun['creados']);
        $this->assertSame($logCount, AuditLog::query()->where('tabla_afectada', 'gestion_periodo')->count());
        $this->assertSame('2026-02-25', $this->period(2026, 1)->fecha_inicio);
        $this->assertSame('2026-08-10', $this->period(2026, 2)->fecha_inicio);
    }

    public function test_la_vigencia_sigue_las_fechas_de_la_plantilla(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', 'America/La_Paz'));
        $this->seed(UserSeeder::class);

        DB::table('periodo')->where('codigo', 2)->update([
            'mes_fin' => 1,
            'dia_fin' => 17,
        ]);
        DB::table('periodo')->where('codigo', 3)->update([
            'dia_inicio' => 18,
        ]);

        $result = app(AcademicPeriodAutomationService::class)->run();

        $this->assertSame('2/2025', $result['vigente']);
        $this->assertTrue($this->period(2025, 2)->vigente);
        $this->assertSame('2026-01-17', $this->period(2025, 2)->fecha_fin);
    }

    private function period(int $year, int $code): Period
    {
        return Period::query()
            ->join('gestion', 'gestion.id_gestion', '=', 'gestion_periodo.id_gestion')
            ->join('periodo', 'periodo.id_periodo', '=', 'gestion_periodo.id_periodo')
            ->where('gestion.anio', $year)
            ->where('periodo.codigo', $code)
            ->select('gestion_periodo.*')
            ->firstOrFail();
    }
}
