<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Security\AccessCodeGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Generador de códigos de acceso compartido por los docentes invitados (INV) y los auxiliares temporales. */
class AccessCodeGeneratorTest extends TestCase
{
    use DatabaseTransactions;

    private AccessCodeGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->generator = new AccessCodeGenerator();
    }

    private function takeCode(string $code): void
    {
        User::factory()->create(['cod_sis' => $code]);
    }

    public function test_propone_el_prefijo_seguido_de_un_numero_del_rango(): void
    {
        $candidates = iterator_to_array($this->generator->candidates('XYZ', 1000, 9999), false);

        $this->assertNotEmpty($candidates);

        foreach ($candidates as $code) {
            $this->assertMatchesRegularExpression('/^XYZ[1-9][0-9]{3}$/', $code);
        }
    }

    public function test_cuando_el_azar_agota_los_intentos_ofrece_solo_los_codigos_libres(): void
    {
        $this->takeCode('XYZ11');
        $this->takeCode('XYZ12');

        $candidates = iterator_to_array($this->generator->candidates('XYZ', 11, 13), false);
        $fallback = array_slice($candidates, 10);

        $this->assertSame(['XYZ13'], $fallback);
    }

    public function test_primer_libre_omite_los_ocupados_y_devuelve_null_si_no_queda_ninguno(): void
    {
        $this->takeCode('XYZ21');

        $this->assertSame('XYZ22', $this->generator->firstFree('XYZ', 21, 22));

        $this->takeCode('XYZ22');

        $this->assertNull($this->generator->firstFree('XYZ', 21, 22));
    }

    public function test_exists_ignora_las_mayusculas(): void
    {
        $this->takeCode('XYZ31');

        $this->assertTrue($this->generator->exists('XYZ31'));
        $this->assertFalse($this->generator->exists('XYZ32'));
    }

    public function test_reconoce_la_colision_del_codigo_y_no_otras_violaciones(): void
    {
        $this->takeCode('XYZ41');

        try {
            DB::transaction(fn () => User::factory()->create(['cod_sis' => 'XYZ41']));
            $this->fail('El código repetido debía chocar.');
        } catch (QueryException $e) {
            $this->assertTrue($this->generator->isCollision($e));
        }

        try {
            DB::transaction(fn () => User::factory()->create(['cod_sis' => 'XYZ42', 'correo' => null]));
            $this->fail('El correo nulo debía rechazarse.');
        } catch (QueryException $e) {
            $this->assertFalse($this->generator->isCollision($e));
        }
    }
}
