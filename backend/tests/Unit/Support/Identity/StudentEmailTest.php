<?php

namespace Tests\Unit\Support\Identity;

use App\Support\Identity\StudentEmail;
use PHPUnit\Framework\TestCase;

class StudentEmailTest extends TestCase
{
    public function test_usa_el_correo_institucional_si_es_valido(): void
    {
        $this->assertSame('camila.alvarez@umss.edu', StudentEmail::for(' Camila.Alvarez@umss.edu ', '202210443', 'est.umss.edu'));
    }

    public function test_si_no_hay_correo_arma_sis_y_dominio(): void
    {
        $this->assertSame('202210443@est.umss.edu', StudentEmail::for(null, '202210443', 'est.umss.edu'));
        $this->assertSame('202210443@est.umss.edu', StudentEmail::for('', ' 202210443 ', '@est.umss.edu'));
        $this->assertSame('020100021@est.umss.edu', StudentEmail::for('no-es-correo', '020100021', 'est.umss.edu'));
    }
}
