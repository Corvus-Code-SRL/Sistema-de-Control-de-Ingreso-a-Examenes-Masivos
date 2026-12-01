<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/** La API solo responde a los orígenes configurados en SCIEM_CORS_ORIGENES (por defecto, el frontend). */
class CorsOriginsConfigTest extends TestCase
{
    private const ALLOWED = 'https://sciem.example.edu';

    private const INTRUDER = 'https://intruso.example.net';

    public function test_la_configuracion_no_permite_cualquier_origen(): void
    {
        $this->assertNotContains('*', config('cors.allowed_origins'));
        $this->assertNotEmpty(config('cors.allowed_origins'));
        $this->assertFalse(config('cors.supports_credentials'));
    }

    public function test_credenciales_cors_se_pueden_habilitar_para_subdominios(): void
    {
        config(['cors.supports_credentials' => true]);

        $response = $this->preflight(self::ALLOWED);

        $this->assertSame('true', $response->headers->get('Access-Control-Allow-Credentials'));
        $this->assertSame(self::ALLOWED, $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_un_origen_configurado_recibe_las_cabeceras_cors(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED]]);

        $response = $this->preflight(self::ALLOWED);

        $this->assertSame(self::ALLOWED, $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_un_origen_no_configurado_no_queda_autorizado(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED]]);

        $response = $this->preflight(self::INTRUDER);

        // Con un solo origen configurado la respuesta nombra siempre a ese origen: el navegador del intruso la
        // rechaza porque no coincide con el suyo. Nunca debe devolver el origen ajeno ni '*'.
        $this->assertNotSame(self::INTRUDER, $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_con_varios_origenes_solo_responde_al_que_hizo_la_peticion(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED, 'https://admin.example.edu']]);

        $this->assertSame(self::ALLOWED, $this->preflight(self::ALLOWED)->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($this->preflight(self::INTRUDER)->headers->get('Access-Control-Allow-Origin'));
    }

    private function preflight(string $origin)
    {
        return $this->call('OPTIONS', '/api/auth/login', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
    }
}
