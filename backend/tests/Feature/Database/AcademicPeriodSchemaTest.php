<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Forma vigente de gestión, período y oferta académica: el período en curso es `vigente` (un solo por índice
 * parcial), `periodo` es un catálogo sin nombre ni año, el grupo apunta a la oferta de su período y ya no guarda la
 * gestión como texto. El catálogo de cinco períodos y las restricciones de comportamiento están en
 * DatabaseSchemaTest.
 */
class AcademicPeriodSchemaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_periodo_en_curso_es_vigente_y_ya_no_existen_las_columnas_anteriores(): void
    {
        $this->assertTrue(Schema::hasColumns('gestion_periodo', ['vigente', 'estado', 'fecha_inicio', 'fecha_fin']));
        $this->assertFalse(Schema::hasColumn('gestion_periodo', 'activo'));
        $this->assertFalse(Schema::hasColumn('periodo', 'nombre_periodo'));
        $this->assertFalse(Schema::hasColumn('periodo', 'gestion'));
        $this->assertFalse(Schema::hasColumn('grupo', 'gestion'));
        $this->assertFalse(Schema::hasColumn('convocatoria_admision', 'gestion'));
    }

    public function test_el_indice_parcial_permite_a_lo_sumo_un_periodo_vigente(): void
    {
        $definition = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('indexname', 'unq_gestion_periodo_vigente')
            ->value('indexdef');

        $this->assertNotNull($definition);
        $this->assertStringContainsString('UNIQUE', $definition);
        $this->assertStringContainsString('(vigente)', $definition);
        $this->assertStringContainsString('WHERE vigente', $definition);
        $this->assertSame(
            0,
            DB::table('pg_indexes')->where('indexname', 'unq_gestion_periodo_activo')->count()
        );
    }

    public function test_existen_los_indices_de_gestion_periodo_y_oferta_academica(): void
    {
        $expected = [
            'idx_convocatoria_admision_gestion_periodo',
            'idx_gestion_periodo_gestion',
            'idx_gestion_periodo_periodo',
            'idx_grupo_gestion_periodo',
            'idx_oferta_academica_gestion_periodo',
            'idx_oferta_academica_materia_carrera',
            'unq_gestion_periodo_vigente',
        ];

        $found = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->whereIn('indexname', $expected)
            ->orderBy('indexname')
            ->pluck('indexname')
            ->all();

        $this->assertSame($expected, $found);
    }

    public function test_el_grupo_depende_de_la_oferta_de_su_periodo(): void
    {
        $found = DB::table('pg_constraint')
            ->whereRaw("conrelid = 'public.grupo'::regclass")
            ->whereIn('conname', ['unq_grupo', 'fk_grupo_oferta_academica', 'fk_grupo_gestion_periodo'])
            ->orderBy('conname')
            ->pluck('conname')
            ->all();

        $this->assertSame(['fk_grupo_gestion_periodo', 'fk_grupo_oferta_academica', 'unq_grupo'], $found);
        $this->assertStringContainsString(
            'id_gestion_periodo',
            DB::selectOne(
                "select pg_get_constraintdef(oid) as definicion from pg_constraint
                 where conrelid = 'public.grupo'::regclass and conname = 'unq_grupo'"
            )->definicion
        );
    }

    public function test_gestion_periodo_y_oferta_academica_conservan_sus_14_restricciones_de_integridad(): void
    {
        $count = (int) DB::selectOne(
            "select count(*) as n from pg_constraint
             where conrelid in (
                 'public.gestion'::regclass,
                 'public.periodo'::regclass,
                 'public.gestion_periodo'::regclass,
                 'public.oferta_academica'::regclass
             ) and contype in ('p', 'f', 'u', 'c')"
        )->n;

        $this->assertSame(14, $count);
    }
}
