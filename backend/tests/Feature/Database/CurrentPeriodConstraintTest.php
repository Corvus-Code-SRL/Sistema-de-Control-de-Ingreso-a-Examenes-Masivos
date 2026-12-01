<?php

namespace Tests\Feature\Database;

use App\Models\AcademicYear;
use App\Models\Period;
use App\Models\PeriodType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * RNF-20: la base garantiza un solo período vigente (índice parcial) y que el período 0 (Anual) nunca lo sea
 * (trigger). La fila 0 del catálogo se conserva.
 */
class CurrentPeriodConstraintTest extends TestCase
{
    use DatabaseTransactions;

    private const CHECK_VIOLATION = '23514';

    private const UNIQUE_VIOLATION = '23505';

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();

        Period::query()->update(['vigente' => false]);
        $this->year = AcademicYear::query()->firstOrCreate(['anio' => 2031], ['estado' => 'ACTIVO']);
    }

    private function createPeriod(int $code, bool $current): Period
    {
        $type = PeriodType::query()->where('codigo', $code)->firstOrFail();

        return Period::query()->create([
            'id_gestion' => $this->year->id_gestion,
            'id_periodo' => $type->id_periodo,
            'vigente' => $current,
            'estado' => 'ACTIVO',
        ]);
    }

    /** La sentencia fallida corre en un savepoint para que la transacción de la prueba siga usable. */
    private function sqlStateOf(callable $statement): ?string
    {
        try {
            DB::transaction($statement);
        } catch (QueryException $exception) {
            return (string) $exception->getCode();
        }

        return null;
    }

    public function test_el_indice_parcial_rechaza_un_segundo_periodo_vigente(): void
    {
        $this->createPeriod(1, true);

        $state = $this->sqlStateOf(function (): void {
            $this->createPeriod(2, true);
        });

        $this->assertSame(self::UNIQUE_VIOLATION, $state);
        $this->assertSame(1, Period::query()->where('vigente', true)->count());
    }

    public function test_el_periodo_cero_no_puede_crearse_como_vigente(): void
    {
        $state = $this->sqlStateOf(function (): void {
            $this->createPeriod(0, true);
        });

        $this->assertSame(self::CHECK_VIOLATION, $state);
        $this->assertSame(0, Period::query()->where('vigente', true)->count());
    }

    public function test_el_periodo_cero_no_puede_activarse_despues(): void
    {
        $annual = $this->createPeriod(0, false);

        $state = $this->sqlStateOf(function () use ($annual): void {
            $annual->forceFill(['vigente' => true])->save();
        });

        $this->assertSame(self::CHECK_VIOLATION, $state);
        $this->assertFalse($annual->fresh()->vigente);
    }

    public function test_un_periodo_cero_no_vigente_y_la_fila_del_catalogo_se_conservan(): void
    {
        $annual = $this->createPeriod(0, false);
        $current = $this->createPeriod(1, true);

        $this->assertTrue(Period::query()->whereKey($annual->id_gestion_periodo)->exists());
        $this->assertTrue($current->fresh()->vigente);
        $this->assertSame('Anual', PeriodType::query()->where('codigo', 0)->value('nombre'));
    }

    public function test_los_periodos_1_a_4_siguen_pudiendo_ser_vigentes(): void
    {
        foreach ([1, 2, 3, 4] as $code) {
            Period::query()->update(['vigente' => false]);
            $period = $this->createPeriod($code, true);

            $this->assertTrue($period->fresh()->vigente);

            $period->forceFill(['vigente' => false])->save();
            $period->delete();
        }
    }
}
