<?php

namespace Tests\Feature\Exams\TemporaryAssistants;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsExamAssistants;
use Tests\TestCase;

/**
 * HU-067: el rol, el tipo de habilitación, el perfil del auxiliar temporal y las acciones de bitácora del
 * esquema, con sus restricciones.
 */
class TemporaryAssistantSchemaTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsExamAssistants;

    private const ACTIONS = [
        'CREAR_AUXILIAR_TEMPORAL' => 'INSERT',
        'REGENERAR_CLAVE_AUXILIAR_TEMPORAL' => 'UPDATE',
        'DESACTIVAR_AUXILIAR_TEMPORAL' => 'UPDATE',
        'VENCER_AUXILIAR_TEMPORAL' => 'UPDATE',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedExamAssistants();
    }

    private function profile(int $examId, string $userId, array $overrides = []): array
    {
        return array_merge(['id_usuario' => $userId, 'id_examen' => $examId, 'ci_hmac' => $this->ciHash('1234567')], $overrides);
    }

    private function assertDatabaseError(callable $write, string $sqlState, string $message): void
    {
        try {
            DB::transaction($write);
            $this->fail($message);
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, (string) $exception->getCode(), $message);
        }
    }

    public function test_el_rol_y_las_cuatro_acciones_existen_una_sola_vez(): void
    {
        $this->assertSame(1, DB::table('rol')->where('nombre_rol', 'Auxiliar temporal')->count());

        foreach (self::ACTIONS as $operation => $type) {
            $this->assertSame(1, DB::table('accion')->where('operacion', $operation)->count(), $operation);
            $this->assertSame($type, DB::table('accion')->where('operacion', $operation)->value('tipo_operacion'));
        }
    }

    public function test_las_habilitaciones_de_grupo_tienen_el_tipo_grupo_por_defecto(): void
    {
        $exam = $this->examWithAssistants();

        $this->assertSame(
            ['GRUPO'],
            DB::table('examen_auxiliar')->where('id_examen', $exam->id_examen)->distinct()->pluck('tipo')->all()
        );
    }

    public function test_el_tipo_de_habilitacion_solo_admite_grupo_o_temporal(): void
    {
        $exam = $this->examWithAssistants();

        $this->assertDatabaseError(
            fn () => DB::table('examen_auxiliar')
                ->where('id_examen', $exam->id_examen)
                ->where('id_usuario', $this->mariaId)
                ->update(['tipo' => 'OTRO']),
            '23514',
            'tipo inválido'
        );
    }

    public function test_el_perfil_exige_motivo_y_fecha_de_fin_juntos_y_un_motivo_conocido(): void
    {
        $exam = $this->examWithAssistants();
        DB::table('examen_auxiliar')->where('id_usuario', $this->mariaId)->update(['tipo' => 'TEMPORAL']);

        $this->assertDatabaseError(
            fn () => DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->mariaId, [
                'motivo_fin' => 'VENCIDO',
            ])),
            '23514',
            'motivo sin fecha de fin'
        );
        $this->assertDatabaseError(
            fn () => DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->mariaId, [
                'fecha_fin' => now(),
                'motivo_fin' => 'OTRO',
            ])),
            '23514',
            'motivo desconocido'
        );

        DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->mariaId, [
            'fecha_fin' => now(),
            'motivo_fin' => 'EXAMEN_CANCELADO',
        ]));
        $this->assertSame(1, DB::table('auxiliar_temporal')->count());
    }

    public function test_un_ci_no_se_repite_entre_los_temporales_vigentes_del_examen(): void
    {
        $exam = $this->examWithAssistants();
        DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->mariaId));

        $this->assertDatabaseError(
            fn () => DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->jorgeId)),
            '23505',
            'CI repetido'
        );

        DB::table('auxiliar_temporal')->where('id_usuario', $this->mariaId)
            ->update(['fecha_fin' => now(), 'motivo_fin' => 'DESACTIVADO']);
        DB::table('auxiliar_temporal')->insert($this->profile($exam->id_examen, $this->jorgeId));

        $this->assertSame(2, DB::table('auxiliar_temporal')->count());
    }

    public function test_el_perfil_solo_existe_para_una_habilitacion_del_mismo_examen(): void
    {
        $this->examWithAssistants();
        $other = $this->createExam(['nombre_examen' => 'Otro examen']);

        $this->assertDatabaseError(
            fn () => DB::table('auxiliar_temporal')->insert($this->profile($other->id_examen, $this->mariaId)),
            '23503',
            'perfil de otro examen'
        );
    }

    public function test_la_bitacora_conoce_la_tabla_y_las_acciones_nuevas(): void
    {
        $this->assertArrayHasKey('auxiliar_temporal', config('sciem.bitacora.tablas'));

        foreach (array_keys(self::ACTIONS) as $operation) {
            $this->assertArrayHasKey($operation, config('sciem.bitacora.etiquetas_accion'), $operation);
        }
    }
}
