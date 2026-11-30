<?php

namespace Tests\Feature;

use App\Support\Database\CiFingerprintBackfill;
use App\Support\Identity\CiFingerprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/**
 * RNF-08: las migraciones que reemplazan el CI en claro por su huella. La base de pruebas ya está en el esquema
 * final; cada prueba vuelve a crear la columna en claro dentro de la transacción (se deshace al terminar).
 */
class CiHmacMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        require_once database_path('migrations/2026_11_29_000001_add_ci_hmac_columns.php');
        require_once database_path('migrations/2026_11_29_000002_drop_plain_ci_columns.php');

        DB::statement('ALTER TABLE public.estudiante ADD COLUMN ci varchar(20)');
    }

    private function student(string $sis, ?string $plain, ?string $hash = null): int
    {
        return (int) DB::table('estudiante')->insertGetId([
            'cod_sis' => $sis,
            'ci' => $plain,
            'ci_hmac' => $hash,
            'nombre' => 'N',
            'apellido_paterno' => 'A',
            'estado' => 'ACTIVO',
        ], 'id_estudiante');
    }

    private function add(): void
    {
        (new \AddCiHmacColumns())->up();
    }

    private function drop(): void
    {
        (new \DropPlainCiColumns())->up();
    }

    public function test_convierte_cada_ci_a_su_huella_canonica_y_deja_nulo_el_que_no_tiene(): void
    {
        $a = $this->student('202600001', '0012345');
        $b = $this->student('202600002', ' 7894561b ');
        $none = $this->student('202600003', null);
        $blank = $this->student('202600004', '   ');

        $this->add();

        $this->assertSame($this->ciHash('0012345'), $this->hash($a));
        $this->assertSame($this->ciHash('7894561-B'), $this->hash($b));
        $this->assertNull($this->hash($none));
        $this->assertNull($this->hash($blank));
    }

    public function test_es_idempotente_y_no_toca_lo_ya_convertido(): void
    {
        $a = $this->student('202600001', '1234567');
        $this->add();
        $first = $this->hash($a);

        $this->add();

        $this->assertSame($first, $this->hash($a));
        $this->assertSame(64, strlen((string) $first));
    }

    /** Llamada directa: en un despliegue real la migración corre en una transacción y el aborto revierte todo. */
    public function test_un_ci_invalido_aborta_sin_perder_los_convertidos_y_sin_mostrar_el_ci(): void
    {
        $good = $this->student('202600001', '1234567');
        $bad = $this->student('202600002', 'AB-??-9');

        try {
            $this->add();
            $this->fail('Debía abortar por el CI inválido.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString((string) $bad, $exception->getMessage());
            $this->assertStringNotContainsString('AB-??-9', $exception->getMessage());
        }

        $this->assertSame($this->ciHash('1234567'), $this->hash($good));
        $this->assertNull($this->hash($bad));
    }

    public function test_calcula_si_el_ci_presentado_historico_coincidia(): void
    {
        $this->add();
        $student = $this->student('202600001', null, $this->ciHash('1234567'));
        DB::statement('ALTER TABLE public.intento_ingreso ADD COLUMN ci_presentado varchar(10)');
        $this->seedExamCatalog();
        $examId = $this->createExam([], [$this->aulaId])->id_examen;
        $insert = fn (string $ci) => DB::table('intento_ingreso')->insertGetId([
            'id_examen' => $examId, 'id_estudiante' => $student, 'cod_sis' => '202600001',
            'id_ambiente' => $this->aulaId, 'id_usuario_controlador' => $this->docenteId, 'registrado_en' => now(),
            'ci_presentado' => $ci, 'ci_hmac_presentado' => $this->ciHash($ci), 'motivo' => 'CI_NO_COINCIDE',
        ], 'id_intento');
        $right = $insert('1234567');
        $wrong = $insert('7654321');

        $this->add();

        $this->assertTrue((bool) DB::table('intento_ingreso')->where('id_intento', $right)->value('ci_coincide'));
        $this->assertFalse((bool) DB::table('intento_ingreso')->where('id_intento', $wrong)->value('ci_coincide'));
    }

    public function test_quitar_el_ci_en_claro_aborta_si_queda_alguno_sin_huella(): void
    {
        $this->student('202600001', '1234567');

        try {
            $this->drop();
            $this->fail('Debía abortar: hay CI sin huella.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('sin huella', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('estudiante', 'ci'));
    }

    public function test_quita_el_ci_en_claro_cuando_todo_tiene_huella(): void
    {
        $id = $this->student('202600001', '1234567');
        $this->add();

        $this->drop();

        $this->assertFalse(Schema::hasColumn('estudiante', 'ci'));
        $this->assertSame($this->ciHash('1234567'), $this->hash($id));
    }

    public function test_el_relleno_por_lotes_cubre_mas_filas_que_un_lote_y_continua_donde_quedo(): void
    {
        $total = CiFingerprintBackfill::BATCH_SIZE + 25;
        $rows = [];
        for ($i = 1; $i <= $total; $i++) {
            $rows[] = [
                'cod_sis' => sprintf('2027%05d', $i), 'ci' => (string) (1000000 + $i),
                'nombre' => 'N', 'apellido_paterno' => 'A', 'estado' => 'ACTIVO',
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('estudiante')->insert($chunk);
        }
        $backfill = new CiFingerprintBackfill($this->app->make(CiFingerprint::class));

        $this->assertSame([], $backfill->run('estudiante', 'id_estudiante', 'ci', 'ci_hmac'));
        $this->assertSame(0, $backfill->pending('estudiante', 'ci', 'ci_hmac')->count());
        $this->assertSame($total, DB::table('estudiante')->whereNotNull('ci_hmac')->count());
        $this->assertSame([], $backfill->run('estudiante', 'id_estudiante', 'ci', 'ci_hmac'));
    }

    public function test_el_mismo_ci_en_dos_estudiantes_se_conserva_para_revision(): void
    {
        $this->student('202600001', '1234567');
        $this->student('202600002', '1234567');

        $this->add();

        $this->assertSame(2, DB::table('estudiante')->where('ci_hmac', $this->ciHash('1234567'))->count());
    }

    private function hash(int $id): ?string
    {
        $value = DB::table('estudiante')->where('id_estudiante', $id)->value('ci_hmac');

        return $value === null ? null : trim((string) $value);
    }
}
