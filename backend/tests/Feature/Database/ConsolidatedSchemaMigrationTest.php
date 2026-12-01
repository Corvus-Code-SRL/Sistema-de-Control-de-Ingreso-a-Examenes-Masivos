<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Migración del esquema único: carga los scripts solo en una base sin objetos propios, reconoce una base ya
 * migrada con las 43 migraciones anteriores y aborta sin cambiar nada en cualquier otro caso.
 *
 * Cada prueba reconstruye el esquema `public` vacío dentro de una transacción (el DDL de PostgreSQL es
 * transaccional) y la revierte siempre, aunque falle una aserción: la base de pruebas queda como estaba.
 */
class ConsolidatedSchemaMigrationTest extends TestCase
{
    private const SCHEMA_SCRIPT = 'schema/sciem_creacion.sql';

    private const DATA_SCRIPT = 'schema/sciem_datos_catalogo.sql';

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        self::assertTestDatabase($connection->getDatabaseName(), $connection->getConfig('host'));

        require_once database_path('migrations/2026_12_01_000000_create_consolidated_schema.php');
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        $this->assertTrue(
            DB::selectOne("select to_regclass('public.estudiante') is not null as existe")->existe,
            'La prueba dejó alterado el esquema de la base de pruebas.'
        );

        parent::tearDown();
    }

    /** Esquema vacío con la tabla `migrations` ya creada, como la deja Laravel antes de ejecutar migraciones. */
    private function startFromEmptySchema(): void
    {
        DB::beginTransaction();
        DB::unprepared('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
        DB::unprepared(
            'CREATE TABLE public.migrations (
                id serial PRIMARY KEY, migration varchar(255) NOT NULL, batch integer NOT NULL
            )'
        );
    }

    private function loadScripts(): void
    {
        DB::unprepared(file_get_contents(database_path(self::SCHEMA_SCRIPT)));
        DB::unprepared(file_get_contents(database_path(self::DATA_SCRIPT)));
    }

    /** @param string[] $names */
    private function registerMigrations(array $names): void
    {
        foreach ($names as $name) {
            DB::table('migrations')->insert(['migration' => $name, 'batch' => 1]);
        }
    }

    private function runMigration(): void
    {
        (new \CreateConsolidatedSchema())->up();
    }

    /** Huella del esquema: relaciones, tipos y funciones de public (sirve también si no hay tablas de catálogo). */
    private function schemaFingerprint(): string
    {
        return md5(json_encode([
            DB::select(
                "select relname, relkind from pg_class where relnamespace = 'public'::regnamespace order by 1, 2"
            ),
            DB::select(
                "select typname, typtype from pg_type where typnamespace = 'public'::regnamespace order by 1, 2"
            ),
            DB::select("select proname from pg_proc where pronamespace = 'public'::regnamespace order by 1"),
        ]));
    }

    private function assertAbortsWithoutChanges(string $expectedMessage): void
    {
        $before = $this->schemaFingerprint();

        try {
            $this->runMigration();
            $this->fail('La migración debía abortar.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no se cambió nada', $exception->getMessage());
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }

        $this->assertSame($before, $this->schemaFingerprint());
    }

    private function assertSchemaLoaded(): void
    {
        $this->assertTrue(DB::selectOne("select to_regclass('public.examen') is not null as existe")->existe);
        $this->assertSame(5, DB::table('periodo')->count());
        $this->assertSame(1, DB::table('rol')->where('nombre_rol', 'Auxiliar temporal')->count());
        $this->assertSame(10, DB::table('accion')->count());
        $this->assertSame(
            1,
            (int) DB::selectOne("select count(*) as n from pg_extension where extname = 'pgcrypto'")->n
        );
    }

    public function test_carga_los_dos_scripts_en_un_esquema_vacio_sin_pgcrypto(): void
    {
        $this->startFromEmptySchema();
        $this->assertSame(
            0,
            (int) DB::selectOne("select count(*) as n from pg_extension where extname = 'pgcrypto'")->n
        );

        $this->runMigration();

        $this->assertSchemaLoaded();
    }

    public function test_carga_los_dos_scripts_en_un_esquema_vacio_con_pgcrypto_ya_creada(): void
    {
        $this->startFromEmptySchema();
        DB::unprepared('CREATE EXTENSION pgcrypto WITH SCHEMA public');

        $this->runMigration();

        $this->assertSchemaLoaded();
    }

    public function test_no_hace_nada_si_la_base_tiene_esquema_y_las_43_migraciones_registradas(): void
    {
        $this->startFromEmptySchema();
        $this->loadScripts();
        $this->registerMigrations(\CreateConsolidatedSchema::REPLACED_MIGRATIONS);
        $before = $this->schemaFingerprint();

        $this->runMigration();

        $this->assertSame($before, $this->schemaFingerprint());
    }

    public function test_no_hace_nada_si_ademas_hay_migraciones_posteriores_registradas(): void
    {
        $this->startFromEmptySchema();
        $this->loadScripts();
        $this->registerMigrations(\CreateConsolidatedSchema::REPLACED_MIGRATIONS);
        $this->registerMigrations(['2027_01_01_000000_una_migracion_posterior']);
        $before = $this->schemaFingerprint();

        $this->runMigration();

        $this->assertSame($before, $this->schemaFingerprint());
    }

    public function test_aborta_si_a_la_base_le_falta_la_ultima_migracion(): void
    {
        $this->startFromEmptySchema();
        $this->loadScripts();
        $names = \CreateConsolidatedSchema::REPLACED_MIGRATIONS;
        $last = array_pop($names);
        $this->registerMigrations($names);

        $this->assertAbortsWithoutChanges($last);
    }

    public function test_aborta_si_la_base_tiene_esquema_pero_ninguna_migracion_registrada(): void
    {
        $this->startFromEmptySchema();
        $this->loadScripts();

        $this->assertAbortsWithoutChanges(\CreateConsolidatedSchema::REPLACED_MIGRATIONS[0]);
    }

    public function test_aborta_si_la_base_esta_a_medias(): void
    {
        $this->startFromEmptySchema();
        DB::unprepared('CREATE TABLE public.estudiante (id_estudiante integer)');
        $this->registerMigrations(array_slice(\CreateConsolidatedSchema::REPLACED_MIGRATIONS, 0, 5));

        $this->assertAbortsWithoutChanges(\CreateConsolidatedSchema::REPLACED_MIGRATIONS[5]);
        $this->assertNull(DB::selectOne("select to_regclass('public.examen') as nombre")->nombre);
    }

    /** @return array<string, array{0: string}> */
    public function singleObjects(): array
    {
        return [
            'una tabla' => ['CREATE TABLE public.suelta (id integer)'],
            'una secuencia' => ['CREATE SEQUENCE public.suelta_seq'],
            'un tipo enum' => ["CREATE TYPE public.estado_suelto AS ENUM ('A', 'B')"],
            'una función' => ['CREATE FUNCTION public.suelta() RETURNS integer LANGUAGE sql AS $$ SELECT 1 $$'],
            'una vista' => ['CREATE VIEW public.suelta_vista AS SELECT 1 AS uno'],
        ];
    }

    /** @dataProvider singleObjects */
    public function test_un_solo_objeto_ajeno_basta_para_no_considerar_vacia_la_base(string $statement): void
    {
        $this->startFromEmptySchema();
        DB::unprepared($statement);

        $this->assertAbortsWithoutChanges(\CreateConsolidatedSchema::REPLACED_MIGRATIONS[0]);
    }

    public function test_la_tabla_de_migraciones_y_sus_objetos_no_cuentan_como_esquema(): void
    {
        $this->startFromEmptySchema();
        $this->registerMigrations(['2019_08_19_000000_create_failed_jobs_table']);

        $this->runMigration();

        $this->assertSchemaLoaded();
    }

    public function test_ninguna_migracion_de_un_paquete_crea_tablas_que_ya_trae_el_esquema(): void
    {
        $paths = $this->app->make('migrator')->paths();

        $this->assertSame([], array_values(array_filter($paths, fn (string $path) => str_contains($path, 'vendor'))));
    }

    public function test_el_down_se_niega_a_revertir(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no es reversible');

        (new \CreateConsolidatedSchema())->down();
    }

    public function test_las_43_migraciones_reemplazadas_son_distintas_y_estan_ordenadas(): void
    {
        $names = \CreateConsolidatedSchema::REPLACED_MIGRATIONS;
        $sorted = $names;
        sort($sorted, SORT_STRING);

        $this->assertCount(43, $names);
        $this->assertCount(43, array_unique($names));
        $this->assertSame($sorted, $names);
    }

    public function test_los_scripts_estan_en_lf_porque_con_crlf_cambiaria_el_cuerpo_de_las_funciones(): void
    {
        foreach ([self::SCHEMA_SCRIPT, self::DATA_SCRIPT] as $script) {
            $this->assertStringNotContainsString("\r", file_get_contents(database_path($script)), $script);
        }
    }
}
