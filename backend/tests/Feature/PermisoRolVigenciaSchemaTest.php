<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeedsSecurityAccounts;
use Tests\TestCase;

/**
 * RNF-01: vigencia de permiso_rol (fecha de inicio con valor por defecto, fecha de fin opcional y no anterior al
 * inicio, varios tramos cerrados y uno abierto por par).
 */
class PermisoRolVigenciaSchemaTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsSecurityAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSecurityAccounts();
    }

    private function newPermission(): int
    {
        return (int) DB::table('permiso')->insertGetId(['nombre_permiso' => 'prueba_rnf01'], 'id_permiso');
    }

    public function test_una_fila_sin_fechas_empieza_vigente_desde_ahora_y_sin_fin(): void
    {
        $this->assertTrue(Schema::hasColumns('permiso_rol', ['fecha_inicio', 'fecha_fin']));

        $permission = $this->newPermission();
        DB::table('permiso_rol')->insert([
            'id_permiso' => $permission,
            'id_rol' => $this->roleId(Role::DOCENTE),
            'estado' => 'ACTIVO',
        ]);

        $row = DB::table('permiso_rol')->where('id_permiso', $permission)->first();
        $this->assertNotNull($row->fecha_inicio);
        $this->assertNull($row->fecha_fin);
    }

    public function test_la_fecha_fin_no_puede_ser_anterior_a_la_de_inicio(): void
    {
        try {
            DB::transaction(fn () => DB::table('permiso_rol')->insert([
                'id_permiso' => $this->newPermission(),
                'id_rol' => $this->roleId(Role::DOCENTE),
                'estado' => 'ACTIVO',
                'fecha_inicio' => '2026-11-10 00:00:00+00',
                'fecha_fin' => '2026-11-01 00:00:00+00',
            ]));
            $this->fail('La base debía rechazar una fecha de fin anterior al inicio.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', (string) $exception->getCode());
        }
    }

    public function test_el_mismo_par_puede_tener_varios_tramos_cerrados_y_uno_abierto(): void
    {
        $permission = $this->newPermission();
        $role = $this->roleId(Role::DOCENTE);

        DB::table('permiso_rol')->insert([
            ['id_permiso' => $permission, 'id_rol' => $role, 'estado' => 'ACTIVO',
                'fecha_inicio' => '2026-06-01 00:00:00+00', 'fecha_fin' => '2026-08-01 00:00:00+00'],
            ['id_permiso' => $permission, 'id_rol' => $role, 'estado' => 'ACTIVO',
                'fecha_inicio' => '2026-09-01 00:00:00+00', 'fecha_fin' => null],
        ]);

        $this->assertSame(2, DB::table('permiso_rol')->where('id_permiso', $permission)->count());
    }
}
