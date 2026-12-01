<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Registro de sesiones: columnas de la sesión (sin las del proceso) y restricciones de la salida
 * (motivo conocido, hora y motivo juntos, salida no anterior al ingreso).
 */
class SesionRegistrySchemaTest extends TestCase
{
    use DatabaseTransactions;

    private const CHECK_VIOLATION = '23514';

    /**
     * @param array<string, int|string> $values columnas de `sesion` que la prueba fija
     */
    private function insertSession(array $values): void
    {
        DB::table('sesion')->insert($values + [
            'id_usuario' => User::factory()->create()->id_usuario,
            'ip_direccion' => '10.0.0.5',
            'hora_ingreso' => '2026-11-26 08:00:00+00',
        ]);
    }

    /** @param array<string, int|string> $values */
    private function assertSessionRejected(array $values): void
    {
        try {
            DB::transaction(fn () => $this->insertSession($values));
            $this->fail('La base debía rechazar la sesión.');
        } catch (QueryException $exception) {
            $this->assertSame(self::CHECK_VIOLATION, (string) $exception->getCode());
        }
    }

    public function test_no_tiene_las_columnas_del_proceso_y_tiene_las_de_la_sesion(): void
    {
        $this->assertFalse(Schema::hasColumn('sesion', 'pid'));
        $this->assertFalse(Schema::hasColumn('sesion', 'num_puerto'));

        foreach (['id_token', 'agente', 'hora_salida', 'motivo_salida'] as $column) {
            $this->assertTrue(Schema::hasColumn('sesion', $column), $column);
        }
    }

    public function test_el_motivo_de_salida_solo_admite_los_tres_valores(): void
    {
        $this->assertSessionRejected(['hora_salida' => '2026-11-26 09:00:00+00', 'motivo_salida' => 'OTRO']);
    }

    public function test_hora_y_motivo_de_salida_van_juntos(): void
    {
        $this->assertSessionRejected(['hora_salida' => '2026-11-26 09:00:00+00']);
    }

    public function test_la_salida_no_puede_ser_anterior_al_ingreso(): void
    {
        $this->assertSessionRejected(['hora_salida' => '2026-11-26 07:00:00+00', 'motivo_salida' => 'CIERRE']);
    }
}
