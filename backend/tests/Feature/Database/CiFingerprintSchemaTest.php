<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * RNF-08: el CI solo existe como huella HMAC. Ninguna tabla guarda el CI en claro, todas las columnas de huella
 * exigen el formato hexadecimal de 64 caracteres, el postulante no repite huella y el auxiliar temporal vigente
 * tampoco la repite dentro de un examen.
 */
class CiFingerprintSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private const CHECK_VIOLATION = '23514';

    private const UNIQUE_VIOLATION = '23505';

    private const HMAC_PATTERN = '^[0-9a-f]{64}$';

    /** @return array<string, array{0: string, 1: string, 2: string}> tabla, columna de la huella, restricción */
    public function fingerprintColumns(): array
    {
        return [
            'estudiante' => ['estudiante', 'ci_hmac', 'chk_estudiante_ci_hmac'],
            'postulante' => ['postulante', 'ci_hmac', 'chk_postulante_ci_hmac'],
            'auxiliar temporal' => ['auxiliar_temporal', 'ci_hmac', 'chk_auxiliar_temporal_ci_hmac'],
            'intento de ingreso' => ['intento_ingreso', 'ci_hmac_presentado', 'chk_intento_ingreso_ci_hmac'],
        ];
    }

    public function test_ninguna_tabla_guarda_el_ci_en_claro(): void
    {
        foreach (['estudiante', 'postulante', 'auxiliar_temporal'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'ci'), "{$table}.ci no debe existir");
        }

        $this->assertFalse(Schema::hasColumn('intento_ingreso', 'ci_presentado'));
        $this->assertTrue(Schema::hasColumn('intento_ingreso', 'ci_coincide'));
    }

    /** @dataProvider fingerprintColumns */
    public function test_la_huella_exige_el_formato_hexadecimal_de_64_caracteres(
        string $table,
        string $column,
        string $constraint
    ): void {
        $definition = DB::selectOne(
            "select pg_get_constraintdef(oid) as definicion from pg_constraint
             where conrelid = ?::regclass and conname = ? and contype = 'c'",
            ["public.{$table}", $constraint]
        );

        $this->assertNotNull($definition, "Falta {$constraint} en {$table}.");
        $this->assertStringContainsString($column, $definition->definicion);
        $this->assertStringContainsString(self::HMAC_PATTERN, $definition->definicion);
    }

    public function test_el_estudiante_rechaza_una_huella_mal_formada_con_su_restriccion(): void
    {
        $this->assertRejected(
            fn () => $this->insertStudent('202400005', '1234567'),
            self::CHECK_VIOLATION,
            'chk_estudiante_ci_hmac'
        );
    }

    public function test_el_postulante_rechaza_una_huella_mal_formada_o_repetida(): void
    {
        $this->assertRejected(
            fn () => $this->insertApplicant('1234567'),
            self::CHECK_VIOLATION,
            'chk_postulante_ci_hmac'
        );

        $this->insertApplicant($this->ciHash('1234567'));

        $this->assertRejected(
            fn () => $this->insertApplicant($this->ciHash('1234567')),
            self::UNIQUE_VIOLATION,
            'unq_postulante_ci_hmac'
        );
    }

    public function test_el_indice_de_busqueda_del_estudiante_solo_cubre_las_filas_con_huella(): void
    {
        $definition = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('indexname', 'idx_estudiante_ci_hmac')
            ->value('indexdef');

        $this->assertNotNull($definition);
        $this->assertStringContainsString('(ci_hmac)', $definition);
        $this->assertStringContainsString('WHERE (ci_hmac IS NOT NULL)', $definition);
    }

    public function test_el_indice_del_auxiliar_temporal_es_unico_solo_mientras_esta_vigente(): void
    {
        $definition = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('indexname', 'unq_auxiliar_temporal_examen_ci_hmac_vigente')
            ->value('indexdef');

        $this->assertNotNull($definition);
        $this->assertStringContainsString('UNIQUE', $definition);
        $this->assertStringContainsString('(id_examen, ci_hmac)', $definition);
        $this->assertStringContainsString('WHERE (fecha_fin IS NULL)', $definition);
    }

    private function assertRejected(callable $operation, string $sqlState, string $constraint): void
    {
        try {
            DB::transaction($operation);
            $this->fail("La base debía rechazar la fila ({$constraint}).");
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, (string) $exception->getCode());
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }

    private function insertStudent(string $sisCode, string $fingerprint): void
    {
        DB::table('estudiante')->insert([
            'cod_sis' => $sisCode,
            'ci_hmac' => $fingerprint,
            'nombre' => 'Nombre',
            'apellido_paterno' => 'Apellido',
            'estado' => 'ACTIVO',
        ]);
    }

    private function insertApplicant(string $fingerprint): void
    {
        DB::table('postulante')->insert([
            'nombres' => 'Nombre',
            'apellido_paterno' => 'Apellido',
            'estado' => 'ACTIVO',
            'ci_hmac' => $fingerprint,
        ]);
    }
}
