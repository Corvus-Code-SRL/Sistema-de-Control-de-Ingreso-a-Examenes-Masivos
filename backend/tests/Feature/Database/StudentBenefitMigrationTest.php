<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\SeedsExamCatalog;
use Tests\TestCase;

/**
 * Migración que reemplaza las situaciones excepcionales por los beneficios: es repetible, no tumba el deploy y
 * no borra lo que todavía se use (filas de `situacion_examen` en producción o acciones de la bitácora).
 */
class StudentBenefitMigrationTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamCatalog;

    private const RETIRED = ['CAMBIAR_AMBIENTE', 'OBSERVAR_IDENTIDAD'];

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        require_once database_path('migrations/2026_12_09_000000_create_estudiante_beneficio.php');
        $this->migration = new \CreateEstudianteBeneficio();
    }

    private function createLegacyTable(int $rows): void
    {
        DB::statement('CREATE TABLE public.situacion_examen (id_situacion integer PRIMARY KEY)');

        for ($id = 1; $id <= $rows; $id++) {
            DB::table('situacion_examen')->insert(['id_situacion' => $id]);
        }
    }

    private function legacyTableExists(): bool
    {
        return DB::selectOne("select to_regclass('public.situacion_examen') is not null as existe")->existe;
    }

    private function insertRetiredActions(): void
    {
        foreach (self::RETIRED as $operation) {
            DB::table('accion')->updateOrInsert(
                ['operacion' => $operation],
                ['tipo_operacion' => 'UPDATE', 'descripcion' => $operation]
            );
        }
    }

    public function test_es_repetible_y_deja_una_sola_accion_y_la_tabla_de_beneficios(): void
    {
        $this->migration->up();
        $this->migration->up();

        $this->assertTrue(
            DB::selectOne("select to_regclass('public.estudiante_beneficio') is not null as existe")->existe
        );
        $this->assertSame(
            1,
            DB::table('accion')->where('operacion', 'REGISTRAR_ESTUDIANTE_BENEFICIO')->count()
        );
    }

    public function test_en_local_elimina_situacion_examen_aunque_tenga_filas(): void
    {
        $this->createLegacyTable(2);

        $this->migration->up();

        $this->assertFalse($this->legacyTableExists());
    }

    public function test_en_produccion_elimina_situacion_examen_si_esta_vacia(): void
    {
        $this->createLegacyTable(0);
        $this->app->detectEnvironment(fn () => 'production');

        $this->migration->up();

        $this->assertFalse($this->legacyTableExists());
    }

    public function test_en_produccion_conserva_situacion_examen_con_filas_y_avisa_sin_fallar(): void
    {
        $this->createLegacyTable(3);
        $this->app->detectEnvironment(fn () => 'production');
        Log::spy();

        $this->migration->up();

        $this->assertTrue($this->legacyTableExists());
        $this->assertSame(3, DB::table('situacion_examen')->count());
        Log::shouldHaveReceived('warning')->once();
        $this->assertTrue(
            DB::selectOne("select to_regclass('public.estudiante_beneficio') is not null as existe")->existe
        );
    }

    public function test_elimina_las_acciones_retiradas_que_la_bitacora_no_usa(): void
    {
        $this->insertRetiredActions();

        $this->migration->up();

        $this->assertSame(0, DB::table('accion')->whereIn('operacion', self::RETIRED)->count());
    }

    public function test_conserva_la_accion_retirada_que_la_bitacora_todavia_usa(): void
    {
        $this->seedExamCatalog();
        $this->insertRetiredActions();
        DB::table('log')->insert([
            'id_usuario' => $this->docenteId,
            'id_accion' => DB::table('accion')->where('operacion', 'CAMBIAR_AMBIENTE')->value('id_accion'),
            'tabla_afectada' => 'examen_estudiante',
        ]);

        $this->migration->up();

        $this->assertSame(
            ['CAMBIAR_AMBIENTE'],
            DB::table('accion')->whereIn('operacion', self::RETIRED)->pluck('operacion')->all()
        );
    }
}
