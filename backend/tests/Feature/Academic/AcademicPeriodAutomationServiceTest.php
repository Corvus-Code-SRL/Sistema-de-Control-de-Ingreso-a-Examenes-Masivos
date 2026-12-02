<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Period;
use App\Models\PeriodType;
use App\Services\Academic\AcademicPeriodAutomationService;
use App\Support\SystemActor;
use Carbon\Carbon;
use Database\Seeders\AcademicPeriodSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * RNF-20: el despliegue deja un período vigente solo si no hay ninguno, y la tarea diaria lo reemplaza únicamente
 * cuando su fecha de fin ya pasó. Las fechas salen de la plantilla de `periodo` y la hora, de America/La_Paz.
 */
class AcademicPeriodAutomationServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function today(string $date): void
    {
        Carbon::setTestNow(Carbon::parse($date . ' 12:00:00', 'America/La_Paz'));
        $this->seed(UserSeeder::class);
    }

    private function automation(): AcademicPeriodAutomationService
    {
        return app(AcademicPeriodAutomationService::class);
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

    private function currentLabel(): ?string
    {
        $current = Period::query()->current()->first();

        return $current === null ? null : Period::query()->withLabel()->findOrFail($current->id_gestion_periodo)->label;
    }

    private function auditCount(): int
    {
        return AuditLog::query()->where('tabla_afectada', 'gestion_periodo')->count();
    }

    private function makeCurrent(Period $period): void
    {
        Period::query()->update(['vigente' => false]);
        $period->forceFill(['vigente' => true])->save();
    }

    public function test_el_bootstrap_crea_doce_periodos_y_activa_el_de_hoy_si_no_hay_vigente(): void
    {
        $this->today('2026-03-10');

        $result = $this->automation()->bootstrap();

        $this->assertSame(12, $result['creados']);
        $this->assertSame('1/2026', $result['vigente']);
        $this->assertTrue($result['cambio']);
        $this->assertSame('1/2026', $this->currentLabel());
        $this->assertSame(1, Period::query()->where('vigente', true)->count());
        $this->assertSame('2026-02-20', $this->period(2026, 1)->fecha_inicio);
        $this->assertSame('2026-07-07', $this->period(2026, 1)->fecha_fin);
        $this->assertSame('2026-12-31', $this->period(2026, 2)->fecha_fin);
        $this->assertSame(0, Period::query()
            ->join('periodo', 'periodo.id_periodo', '=', 'gestion_periodo.id_periodo')
            ->where('periodo.codigo', 0)->count());
    }

    public function test_el_seeder_hace_lo_mismo_que_el_bootstrap(): void
    {
        $this->today('2026-08-20');

        $this->seed(AcademicPeriodSeeder::class);

        $this->assertSame('2/2026', $this->currentLabel());
    }

    public function test_el_bootstrap_firma_la_bitacora_con_la_cuenta_de_sistema(): void
    {
        $this->today('2026-03-10');

        $this->automation()->bootstrap();

        $logs = AuditLog::query()->where('tabla_afectada', 'gestion_periodo')->get();
        $this->assertNotEmpty($logs);

        foreach ($logs as $log) {
            $this->assertSame((string) app(SystemActor::class)->id(), $log->id_usuario);
        }
    }

    public function test_el_bootstrap_nunca_cambia_un_periodo_vigente_existente(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $this->makeCurrent($this->period(2026, 3));

        $result = $this->automation()->bootstrap();

        $this->assertSame(0, $result['creados']);
        $this->assertFalse($result['cambio']);
        $this->assertSame('3/2026', $this->currentLabel());
    }

    public function test_el_bootstrap_es_idempotente(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $logs = $this->auditCount();

        $second = $this->automation()->bootstrap();

        $this->assertSame(0, $second['creados']);
        $this->assertFalse($second['cambio']);
        $this->assertSame($logs, $this->auditCount());
        $this->assertSame(12, Period::query()->count());
    }

    public function test_el_bootstrap_conserva_las_fechas_ajustadas_y_completa_las_vacias(): void
    {
        $this->today('2026-01-15');
        $year = AcademicYear::query()->firstOrCreate(['anio' => 2026], ['estado' => 'ACTIVO']);
        $first = PeriodType::query()->where('codigo', 1)->firstOrFail();
        $second = PeriodType::query()->where('codigo', 2)->firstOrFail();

        foreach ([[$first, '2026-02-25', '2026-07-10'], [$second, '2026-08-10', null]] as [$type, $start, $end]) {
            Period::query()->create([
                'id_gestion' => $year->id_gestion,
                'id_periodo' => $type->id_periodo,
                'fecha_inicio' => $start,
                'fecha_fin' => $end,
                'vigente' => false,
                'estado' => 'ACTIVO',
            ]);
        }

        $result = $this->automation()->bootstrap();

        $this->assertSame(10, $result['creados']);
        $this->assertSame('3/2026', $result['vigente']);
        $this->assertSame('2026-02-25', $this->period(2026, 1)->fecha_inicio);
        $this->assertSame('2026-07-10', $this->period(2026, 1)->fecha_fin);
        $this->assertSame('2026-08-10', $this->period(2026, 2)->fecha_inicio);
        $this->assertSame('2026-12-31', $this->period(2026, 2)->fecha_fin);
    }

    public function test_en_el_receso_de_enero_el_vigente_es_el_ultimo_periodo_terminado(): void
    {
        $this->today('2026-01-05');

        $result = $this->automation()->bootstrap();

        $this->assertSame('2/2025', $result['vigente']);
        $this->assertSame('2025-12-31', $this->period(2025, 2)->fecha_fin);
    }

    public function test_la_vigencia_sigue_las_fechas_guardadas_y_no_una_fecha_fija(): void
    {
        $this->today('2026-01-15');
        $this->automation()->bootstrap();
        $this->period(2026, 3)->forceFill(['fecha_inicio' => '2026-01-20'])->save();
        $this->period(2025, 2)->forceFill(['fecha_fin' => '2026-01-19'])->save();
        Period::query()->update(['vigente' => false]);

        $result = $this->automation()->bootstrap();

        $this->assertSame('2/2025', $result['vigente']);
    }

    public function test_la_tarea_diaria_respeta_un_vigente_cuyo_fin_no_paso(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $this->period(2026, 1)->forceFill(['fecha_fin' => '2026-07-31'])->save();
        $this->today('2026-07-20');

        $result = $this->automation()->advance();

        $this->assertFalse($result['cambio']);
        $this->assertSame('1/2026', $this->currentLabel());
    }

    public function test_la_tarea_diaria_cambia_el_vigente_pasada_su_fecha_de_fin_y_lo_audita(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $logs = $this->auditCount();
        $this->today('2026-07-08');

        $result = $this->automation()->advance();

        $this->assertTrue($result['cambio']);
        $this->assertSame('4/2026', $result['vigente']);
        $this->assertSame('4/2026', $this->currentLabel());
        $this->assertSame(1, Period::query()->where('vigente', true)->count());
        $this->assertSame($logs + 2, $this->auditCount());
    }

    public function test_la_tarea_diaria_no_cambia_nada_si_el_vigente_es_el_de_hoy(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $logs = $this->auditCount();

        $result = $this->automation()->advance();

        $this->assertFalse($result['cambio']);
        $this->assertSame($logs, $this->auditCount());
    }

    public function test_la_tarea_diaria_nunca_activa_el_periodo_cero(): void
    {
        $this->today('2026-03-10');
        $this->automation()->bootstrap();
        $annual = PeriodType::query()->where('codigo', 0)->firstOrFail();
        $year = AcademicYear::query()->where('anio', 2026)->firstOrFail();
        Period::query()->create([
            'id_gestion' => $year->id_gestion,
            'id_periodo' => $annual->id_periodo,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
            'vigente' => false,
            'estado' => 'ACTIVO',
        ]);
        $this->today('2026-07-08');

        $this->automation()->advance();

        $this->assertSame('4/2026', $this->currentLabel());
    }

    public function test_el_comando_ejecuta_la_tarea_diaria(): void
    {
        $this->today('2026-03-10');

        $this->artisan('sciem:automatizar-periodos')
            ->expectsOutput('Periodos nuevos: 12. Vigente: 1/2026. Se cambió el vigente.')
            ->assertExitCode(0);
    }
}
