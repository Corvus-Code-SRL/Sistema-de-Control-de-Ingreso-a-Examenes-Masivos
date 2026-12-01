<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsAssistantManagement;
use Tests\TestCase;

/**
 * HU-023: restricciones de examen_estudiante para el estudiante excepcional (fila completa o nómina normal,
 * grupo y carrera existentes en el examen y en la oferta, grupo efectivo generado).
 */
class ExamRosterExceptionalStudentSchemaTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsAssistantManagement;

    private const FOREIGN_KEY_VIOLATION = '23503';

    private const CHECK_VIOLATION = '23514';

    private const REASON = 'Convalidación aprobada';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAssistantManagement();
    }

    private function studentId(string $sis): int
    {
        return (int) DB::table('estudiante')->insertGetId([
            'cod_sis' => $sis,
            'ci_hmac' => $this->ciHash($sis),
            'nombre' => 'Estudiante',
            'apellido_paterno' => $sis,
            'estado' => 'ACTIVO',
        ], 'id_estudiante');
    }

    /** Fila excepcional completa y válida para el examen base, con los datos que pide el CHECK. */
    private function exceptionalRow(int $studentId, array $overrides = []): array
    {
        $group = DB::table('grupo')->where('id_grupo', $this->grupoPropioId)->first();
        DB::table('grupo_oferta')->insertOrIgnore([
            'id_grupo' => $this->grupoPropioId,
            'id_carrera' => $group->id_carrera,
            'id_materia' => $group->id_materia,
            'id_gestion_periodo' => $group->id_gestion_periodo,
        ]);

        return array_merge([
            'id_examen' => $this->examId,
            'id_estudiante' => $studentId,
            'id_grupo' => null,
            'estado_habilitacion' => 'HABILITADO',
            'estado_ingreso' => 'NO_INGRESO',
            'es_excepcional' => true,
            'motivo_excepcional' => self::REASON,
            'id_usuario_docente_excepcional' => $this->docenteId,
            'id_grupo_excepcional' => $this->grupoPropioId,
            'id_carrera_excepcional' => $group->id_carrera,
        ], $overrides);
    }

    private function assertRejected(callable $write, string $sqlState, string $case = ''): void
    {
        DB::statement('SAVEPOINT antes_de_escribir');

        try {
            $write();
            $this->fail('La base debía rechazar la escritura. ' . $case);
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, (string) $exception->getCode(), $case);
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT antes_de_escribir');
        }
    }

    public function test_conserva_la_fk_de_la_nomina_y_la_unicidad_por_examen_y_estudiante(): void
    {
        $definitions = collect(DB::select(
            "select conname from pg_constraint where conrelid = 'public.examen_estudiante'::regclass"
        ))->pluck('conname')->all();

        $this->assertContains('fk_examen_estudiante_grupo_estudiante', $definitions);
        $this->assertContains('pk_examen_estudiante', $definitions);

        // Una fila normal sigue exigiendo que el estudiante figure en el grupo.
        $outsider = $this->studentId('202600555');
        $this->assertRejected(fn () => DB::table('examen_estudiante')->insert([
            'id_examen' => $this->examId,
            'id_estudiante' => $outsider,
            'id_grupo' => $this->grupoPropioId,
            'estado_habilitacion' => 'HABILITADO',
            'estado_ingreso' => 'NO_INGRESO',
        ]), self::FOREIGN_KEY_VIOLATION);
    }

    public function test_el_check_solo_admite_una_fila_normal_o_un_excepcional_completo(): void
    {
        $student = $this->studentId('202600556');

        DB::table('examen_estudiante')->insert($this->exceptionalRow($student));
        $this->assertSame(
            $this->grupoPropioId,
            (int) DB::table('examen_estudiante')->where('id_estudiante', $student)->value('id_grupo_efectivo')
        );
        DB::table('examen_estudiante')->where('id_estudiante', $student)->delete();

        $invalid = [
            'excepcional con id_grupo' => ['id_grupo' => $this->grupoPropioId],
            'excepcional sin motivo' => ['motivo_excepcional' => null],
            'excepcional con motivo en blanco' => ['motivo_excepcional' => '   '],
            'excepcional sin docente' => ['id_usuario_docente_excepcional' => null],
            'excepcional sin grupo' => ['id_grupo_excepcional' => null],
            'excepcional sin carrera' => ['id_carrera_excepcional' => null],
            'normal sin id_grupo' => ['es_excepcional' => false, 'motivo_excepcional' => null,
                'id_usuario_docente_excepcional' => null, 'id_grupo_excepcional' => null,
                'id_carrera_excepcional' => null],
            'normal con datos de excepcional' => ['es_excepcional' => false, 'id_grupo' => $this->grupoPropioId],
        ];

        foreach ($invalid as $case => $overrides) {
            $this->assertRejected(fn () => DB::table('examen_estudiante')
                ->insert($this->exceptionalRow($student, $overrides)), self::CHECK_VIOLATION, $case);
        }
    }

    public function test_el_grupo_y_la_carrera_del_excepcional_deben_existir_en_el_examen_y_en_la_oferta(): void
    {
        $student = $this->studentId('202600557');

        $this->assertRejected(fn () => DB::table('examen_estudiante')
            ->insert($this->exceptionalRow($student, ['id_grupo_excepcional' => $this->grupoAjenoId])),
            self::FOREIGN_KEY_VIOLATION, 'grupo que no está en el examen');
        $this->assertRejected(fn () => DB::table('examen_estudiante')
            ->insert($this->exceptionalRow($student, ['id_carrera_excepcional' => 2147483000])),
            self::FOREIGN_KEY_VIOLATION, 'carrera fuera de la oferta');
    }

    public function test_ninguna_restriccion_queda_sin_validar(): void
    {
        $notValidated = DB::select(
            "select conname from pg_constraint
              where conrelid = 'public.examen_estudiante'::regclass and not convalidated"
        );

        $this->assertSame([], $notValidated);
    }

    public function test_id_grupo_efectivo_es_una_columna_generada(): void
    {
        $this->assertSame('STORED', DB::selectOne(
            "select case when is_generated = 'ALWAYS' then 'STORED' end as g from information_schema.columns
              where table_name = 'examen_estudiante' and column_name = 'id_grupo_efectivo'"
        )->g);
    }
}
