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
        config(['cors.allowed_origins' => [self::ALLOWED], 'cors.supports_credentials' => true]);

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

    public function test_la_respuesta_expone_retry_after_al_origen_permitido(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED]]);

        $response = $this->call('GET', '/api/ruta-inexistente-cors', [], [], [], [
            'HTTP_ORIGIN' => self::ALLOWED,
            'HTTP_ACCEPT' => 'application/json',
        ]);

        // Sin esta cabecera expuesta, el navegador no deja leer Retry-After a JavaScript entre orígenes.
        $this->assertStringContainsString(
            'Retry-After',
            (string) $response->headers->get('Access-Control-Expose-Headers')
        );
    }

    public function test_el_preflight_acepta_x_requested_with_y_content_type(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED]]);

        $response = $this->preflight(self::ALLOWED, 'content-type,x-requested-with');

        // TokenFromCookie solo acepta la cookie con X-Requested-With: el preflight debe permitirla.
        $allowed = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));
        $this->assertStringContainsString('x-requested-with', $allowed);
        $this->assertStringContainsString('content-type', $allowed);
    }

    public function test_las_credenciales_cors_se_leen_del_entorno_y_por_defecto_estan_apagadas(): void
    {
        $this->assertFalse($this->corsConfigWithEnv('SCIEM_CORS_CREDENCIALES', null)['supports_credentials']);
        $this->assertTrue($this->corsConfigWithEnv('SCIEM_CORS_CREDENCIALES', 'true')['supports_credentials']);
        $this->assertFalse($this->corsConfigWithEnv('SCIEM_CORS_CREDENCIALES', 'false')['supports_credentials']);
    }

    public function test_la_cache_del_preflight_se_lee_del_entorno_y_por_defecto_son_600_segundos(): void
    {
        $this->assertSame(600, $this->corsConfigWithEnv('SCIEM_CORS_MAX_AGE', null)['max_age']);
        $this->assertSame(120, $this->corsConfigWithEnv('SCIEM_CORS_MAX_AGE', '120')['max_age']);
    }

    public function test_el_preflight_devuelve_la_cache_configurada(): void
    {
        config(['cors.allowed_origins' => [self::ALLOWED], 'cors.max_age' => 600]);

        $this->assertSame('600', $this->preflight(self::ALLOWED)->headers->get('Access-Control-Max-Age'));
    }

    /**
     * Evalúa config/cors.php con una variable de entorno fija (o sin definir si $value es null).
     *
     * Deja el entorno como estaba, aunque falle, para no afectar a otras pruebas.
     *
     * @return array<string, array<int, string>|bool|int>
     */
    private function corsConfigWithEnv(string $name, ?string $value): array
    {
        $previousProcess = getenv($name);
        $previousEnv = $_ENV[$name] ?? null;
        $previousServer = $_SERVER[$name] ?? null;

        try {
            if ($value === null) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                putenv($name . '=' . $value);
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }

            return require config_path('cors.php');
        } finally {
            $previousProcess === false ? putenv($name) : putenv($name . '=' . $previousProcess);

            if ($previousEnv === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $previousEnv;
            }

            if ($previousServer === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $previousServer;
            }
        }
    }

    private function preflight(string $origin, string $requestHeaders = '')
    {
        $server = [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ];

        if ($requestHeaders !== '') {
            $server['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] = $requestHeaders;
        }

        return $this->call('OPTIONS', '/api/auth/login', [], [], [], $server);
    }
}
