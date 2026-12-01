<?php

namespace Tests\Feature\Database;

use Database\Seeders\AcademicCatalogSeeder;
use Database\Seeders\ActionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestData\AccountTestDataSeeder;
use Database\Seeders\TestData\AssignmentSampleTestDataSeeder;
use Database\Seeders\TestData\CatalogTestDataSeeder;
use Database\Seeders\TestData\GroupTestDataSeeder;
use Database\Seeders\TestData\TestDataIds as Ids;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Catálogo académico completo (facultad, carrera, materia y materia_carrera) y su convivencia con los datos de
 * prueba locales, que se pueden cargar antes o después del catálogo.
 */
class AcademicCatalogSeederTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * El INSERT ... ON CONFLICT DO NOTHING gasta un id de la secuencia por cada fila propuesta, repetida o no, y
     * las secuencias no vuelven atrás con el rollback de la prueba. Se reinician dentro de la transacción (este
     * ALTER sí se revierte) para que los ids del catálogo no lleguen al rango 9000 de los datos de prueba.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $identities = ['facultad' => 'id_facultad', 'carrera' => 'id_carrera', 'materia' => 'id_materia'];

        foreach ($identities as $table => $column) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} RESTART WITH 1");
        }
    }

    private function counts(): array
    {
        return [
            'facultad' => DB::table('facultad')->count(),
            'carrera' => DB::table('carrera')->count(),
            'materia' => DB::table('materia')->count(),
            'materia_carrera' => DB::table('materia_carrera')->count(),
        ];
    }

    private function nextId(string $table, string $column): int
    {
        return (int) DB::selectOne(
            "select nextval(pg_get_serial_sequence('public.{$table}', '{$column}')) as id"
        )->id;
    }

    private function facultyOfCareer(int $careerId): int
    {
        return (int) DB::table('carrera')->where('id_carrera', $careerId)->value('id_facultad');
    }

    private function seedTestData(): void
    {
        $this->seed([
            RoleSeeder::class,
            ActionSeeder::class,
            AccountTestDataSeeder::class,
            CatalogTestDataSeeder::class,
            GroupTestDataSeeder::class,
            AssignmentSampleTestDataSeeder::class,
        ]);
    }

    public function test_carga_el_catalogo_completo_y_repetirlo_no_duplica_nada(): void
    {
        $this->seed(AcademicCatalogSeeder::class);
        $expected = ['facultad' => 6, 'carrera' => 44, 'materia' => 1676, 'materia_carrera' => 2120];
        $this->assertSame($expected, $this->counts());

        $this->seed(AcademicCatalogSeeder::class);

        $this->assertSame($expected, $this->counts());
        $this->assertSame(
            0,
            DB::table('materia')->select('codigo')->groupBy('codigo')->havingRaw('count(*) > 1')->get()->count()
        );
    }

    public function test_la_secuencia_queda_en_el_maximo_tras_repetir_el_seeder(): void
    {
        foreach (range(1, 3) as $run) {
            $this->seed(AcademicCatalogSeeder::class);
        }

        $this->assertSame(1676 + 1, $this->nextId('materia', 'id_materia'));
        $this->assertSame(44 + 1, $this->nextId('carrera', 'id_carrera'));
        $this->assertSame(6 + 1, $this->nextId('facultad', 'id_facultad'));
    }

    public function test_la_secuencia_termina_por_encima_de_los_ids_fijos_de_los_datos_de_prueba(): void
    {
        $this->seedTestData();

        $this->seed(AcademicCatalogSeeder::class);
        $this->seed(AcademicCatalogSeeder::class);

        $maxSubject = (int) DB::table('materia')->max('id_materia');
        $this->assertGreaterThanOrEqual(Ids::SUBJECT_CALCULUS, $maxSubject);
        $this->assertSame($maxSubject + 1, $this->nextId('materia', 'id_materia'));
        $this->assertSame(
            (int) DB::table('carrera')->max('id_carrera') + 1,
            $this->nextId('carrera', 'id_carrera')
        );
    }

    public function test_ingenieria_de_sistemas_pertenece_a_fcyt_y_tiene_materias(): void
    {
        $this->seed(AcademicCatalogSeeder::class);

        $career = DB::table('carrera')->where('codigo', '411702')->first();

        $this->assertSame('Ingeniería de Sistemas', $career->nombre);
        $this->assertSame('ACTIVO', $career->estado);
        $this->assertSame(
            'FCYT',
            DB::table('facultad')->where('id_facultad', $career->id_facultad)->value('codigo')
        );
        $this->assertGreaterThan(0, DB::table('materia_carrera')->where('id_carrera', $career->id_carrera)->count());
    }

    public function test_conserva_una_facultad_fcyt_que_ya_existia(): void
    {
        DB::table('facultad')->insert([
            'id_facultad' => 777,
            'nombre' => 'Nombre previo de FCYT',
            'codigo' => 'FCYT',
            'estado' => 'ACTIVO',
        ]);

        $this->seed(AcademicCatalogSeeder::class);

        $faculty = DB::table('facultad')->where('codigo', 'FCYT')->first();
        $this->assertSame(777, (int) $faculty->id_facultad);
        $this->assertSame('Nombre previo de FCYT', $faculty->nombre);
        $this->assertSame(6, DB::table('facultad')->count());
        $this->assertSame(
            777,
            (int) DB::table('carrera')->where('codigo', '411702')->value('id_facultad')
        );
    }

    public function test_los_datos_de_prueba_se_cargan_despues_del_catalogo_reutilizando_sus_facultades(): void
    {
        $this->seed(AcademicCatalogSeeder::class);
        $scienceId = (int) DB::table('facultad')->where('codigo', 'FCYT')->value('id_facultad');
        $economicsId = (int) DB::table('facultad')->where('codigo', 'FCE')->value('id_facultad');

        $this->seedTestData();

        $this->assertSame(6, DB::table('facultad')->count());
        $this->assertSame(
            0,
            DB::table('facultad')->whereIn('id_facultad', [Ids::FACULTY_SCIENCE, Ids::FACULTY_ECONOMICS])->count()
        );
        $this->assertSame($scienceId, $this->facultyOfCareer(Ids::CAREER_SYSTEMS));
        $this->assertSame($scienceId, $this->facultyOfCareer(Ids::CAREER_NO_OFFERINGS_SAMPLE));
        $this->assertSame($economicsId, $this->facultyOfCareer(Ids::CAREER_ECONOMICS));
        // Con el catálogo cargado hay dos «Ingeniería de Sistemas»: la de prueba (SIS) y la real (411702).
        $this->assertSame(2, DB::table('carrera')->where('nombre', 'Ingeniería de Sistemas')->count());

        $after = $this->counts();
        $this->seedTestData();

        $this->assertSame($after, $this->counts());
    }

    public function test_el_catalogo_se_carga_despues_de_los_datos_de_prueba(): void
    {
        $this->seedTestData();

        $this->seed(AcademicCatalogSeeder::class);

        $this->assertSame(6, DB::table('facultad')->count());
        $this->assertSame(
            Ids::FACULTY_SCIENCE,
            (int) DB::table('facultad')->where('codigo', 'FCYT')->value('id_facultad')
        );
        $this->assertSame(
            Ids::FACULTY_SCIENCE,
            (int) DB::table('carrera')->where('codigo', '411702')->value('id_facultad')
        );
        $this->assertSame(1, DB::table('materia')->where('codigo', 'MAT-101')->count());
        $this->assertSame(1, DB::table('materia')->where('codigo', '1301031')->count());
    }
}
