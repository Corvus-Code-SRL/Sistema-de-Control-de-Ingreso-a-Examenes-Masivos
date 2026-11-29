<?php

namespace Tests\Feature\Security;

use App\Support\Audit\AuditLogSanitizer;
use App\Support\Identity\CiCipher;
use App\Support\Identity\CiFingerprint;
use App\Support\Identity\CiNumber;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\TestCase;

/** Las claves del CI llegan por el contenedor desde la configuración; los campos del CI no salen en la bitácora. */
class CiKeysWiringTest extends TestCase
{
    public function test_el_contenedor_entrega_huella_y_cifrado_con_las_claves_de_configuracion(): void
    {
        $ci = CiNumber::fromParts('7894561', '1B');

        $this->assertSame(
            hash_hmac('sha256', '7894561-1B', (string) base64_decode('cHJ1ZWJhcy1zY2llbS1obWFjLW5vLXVzYXItZW4tcHI=')),
            app(CiFingerprint::class)->of($ci)
        );
        $this->assertSame('7894561-1B', app(CiCipher::class)->decrypt(app(CiCipher::class)->encrypt($ci)));
    }

    public function test_sin_claves_falla_con_un_mensaje_claro_solo_al_usarlas(): void
    {
        config(['sciem.identidad.ci_cifrado_clave' => '']);
        $cipher = app(CiCipher::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SCIEM_CI_CIFRADO_CLAVE');
        $cipher->encrypt(CiNumber::fromParts('7894561'));
    }

    public function test_la_bitacora_oculta_los_campos_del_ci(): void
    {
        $sanitizer = app(AuditLogSanitizer::class);

        $this->assertTrue($sanitizer->isHidden('ci_cifrado'));
        $this->assertTrue($sanitizer->isHidden('ci_hmac'));
    }

    public function test_el_comando_muestra_dos_claves_distintas(): void
    {
        $this->assertSame(0, Artisan::call('sciem:claves-ci'));
        $output = Artisan::output();

        preg_match('/SCIEM_CI_HMAC_CLAVE=(base64:\S+)/', $output, $hmac);
        preg_match('/SCIEM_CI_CIFRADO_CLAVE=(base64:\S+)/', $output, $cipher);
        $this->assertNotEmpty($hmac);
        $this->assertNotEmpty($cipher);
        $this->assertNotSame($hmac[1], $cipher[1]);
    }
}
