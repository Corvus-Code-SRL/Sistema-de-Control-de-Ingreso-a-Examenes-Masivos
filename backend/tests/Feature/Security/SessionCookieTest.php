<?php

namespace Tests\Feature\Security;

use Database\Seeders\ActionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TestData\AccountTestDataSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El token de sesión viaja en una cookie httpOnly: JavaScript no puede leerlo y un XSS no puede
 * robarlo. Solo se acepta junto con X-Requested-With, que un formulario de otro sitio no puede enviar.
 */
class SessionCookieTest extends TestCase
{
    use DatabaseTransactions;

    private const COOKIE = 'sciem_token';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, ActionSeeder::class, AccountTestDataSeeder::class]);
    }

    public function test_el_login_entrega_el_token_en_una_cookie_httponly_y_no_en_el_json(): void
    {
        $response = $this->login()->assertOk();

        $cookie = $response->getCookie(self::COOKIE);

        $this->assertNotNull($cookie);
        $this->assertNotEmpty($cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', strtolower((string) $cookie->getSameSite()));
        $this->assertSame('/api', $cookie->getPath());
        $this->assertGreaterThan(time(), $cookie->getExpiresTime());

        $response->assertJsonMissingPath('data.token');
        $response->assertJsonMissingPath('data.tipo_token');
        $this->assertNotNull($response->json('data.expira_en'));
    }

    public function test_la_cookie_con_x_requested_with_autentica_la_sesion(): void
    {
        $token = $this->login()->sessionToken();

        $this->withSessionCookie($token)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/auth/yo')
            ->assertOk()
            ->assertJsonPath('data.usuario.cod_sis', '10452');
    }

    public function test_la_cookie_sin_x_requested_with_no_autentica(): void
    {
        $token = $this->login()->sessionToken();

        $this->withSessionCookie($token)->getJson('/api/auth/yo')->assertStatus(401);
    }

    public function test_el_logout_borra_la_cookie_y_el_token_deja_de_servir(): void
    {
        $token = $this->login()->sessionToken();

        $logout = $this->withSessionCookie($token)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson('/api/auth/logout')
            ->assertOk();

        $logout->assertCookieExpired(self::COOKIE);

        $this->withSessionCookie($token)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/auth/yo')
            ->assertStatus(401);
    }

    public function test_un_rechazo_de_login_no_entrega_cookie(): void
    {
        $this->login('incorrecta')->assertStatus(401)->assertCookieMissing(self::COOKIE);
    }

    private function login(string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/auth/login', ['cod_sis' => '10452', 'password' => $password]);
    }

    /** Cada petición resuelve la sesión desde cero, como en producción. */
    private function withSessionCookie(string $token): self
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        // Las peticiones JSON de prueba solo envían cookies con withCredentials().
        return $this->withCredentials()->withUnencryptedCookie(self::COOKIE, $token);
    }
}
