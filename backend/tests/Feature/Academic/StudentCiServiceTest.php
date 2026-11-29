<?php

namespace Tests\Feature\Academic;

use App\Models\Student;
use App\Services\Academic\StudentCiService;
use App\Support\RecordStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Punto de extensión de EX04: captura el CI de un estudiante de nómina que nació sin él.
 */
class StudentCiServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function student(string $sisCode, ?string $ci = null): Student
    {
        return Student::create([
            'cod_sis' => $sisCode,
            'ci_hmac' => $ci === null ? null : $this->ciHash($ci),
            'nombre' => 'ANA',
            'apellido_paterno' => 'PEREZ ROJAS',
            'estado' => RecordStatus::ACTIVE,
        ]);
    }

    private function service(): StudentCiService
    {
        return $this->app->make(StudentCiService::class);
    }

    public function test_guarda_el_ci_de_un_estudiante_que_no_lo_tenia(): void
    {
        $student = $this->student('202400001');

        $result = $this->service()->captureCi($student, ' 1234567 ');

        $this->assertSame($this->ciHash('1234567'), $result->ci_hmac);
        $this->assertDatabaseHas('estudiante', [
            'id_estudiante' => $student->id_estudiante,
            'ci_hmac' => $this->ciHash('1234567'),
        ]);
        $this->assertDatabaseMissing('estudiante', ['id_estudiante' => $student->id_estudiante, 'ci_hmac' => '1234567']);
    }

    public function test_repetir_el_mismo_ci_no_cambia_nada(): void
    {
        $student = $this->student('202400001', '1234567');

        $this->assertSame($this->ciHash('1234567'), $this->service()->captureCi($student, '1234567')->ci_hmac);
    }

    public function test_no_sobrescribe_un_ci_distinto(): void
    {
        $student = $this->student('202400001', '1234567');

        try {
            $this->service()->captureCi($student, '7654321');
            $this->fail('Debía rechazar un CI distinto.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('ci', $exception->errors());
        }

        $this->assertDatabaseHas('estudiante', [
            'id_estudiante' => $student->id_estudiante,
            'ci_hmac' => $this->ciHash('1234567'),
        ]);
    }

    public function test_dos_estudiantes_pueden_registrar_el_mismo_ci_y_se_revisa(): void
    {
        $this->student('202400001', '1234567');
        $other = $this->student('202400002');

        $this->service()->captureCi($other, '1234567');

        $this->assertSame(2, DB::table('estudiante')->where('ci_hmac', $this->ciHash('1234567'))->count());
    }

    public function test_un_ci_con_complemento_se_guarda_en_su_forma_canonica(): void
    {
        $student = $this->student('202400001');

        $this->service()->captureCi($student, '7894561b');

        $this->assertSame($this->ciHash('7894561-B'), $student->ci_hmac);
        $this->assertSame($this->ciHash('7894561B'), $student->ci_hmac);
    }

    /**
     * @dataProvider invalidCis
     */
    public function test_rechaza_un_ci_vacio_o_demasiado_largo(string $ci): void
    {
        $student = $this->student('202400001');

        $this->expectException(ValidationException::class);

        $this->service()->captureCi($student, $ci);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function invalidCis(): array
    {
        return [
            'vacío' => [''],
            'solo espacios' => ['   '],
            'trece caracteres' => ['1234567890123'],
            'letras al inicio' => ['AB123'],
        ];
    }
}
