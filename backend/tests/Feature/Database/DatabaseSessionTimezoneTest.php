<?php

namespace Tests\Feature\Database;

use App\Support\Database\SciemPostgresConnector;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * Laravel envía las fechas como 'Y-m-d H:i:s' en UTC, sin desplazamiento. Si la sesión de PostgreSQL usara la zona
 * del servidor (PGTZ o `timezone` de postgresql.conf, p. ej. America/La_Paz), esa hora se leería como local y el
 * instante guardado quedaría 4 horas adelantado. La conexión fija la zona de la sesión para que no dependa de ello.
 */
class DatabaseSessionTimezoneTest extends TestCase
{
    private const SERVER_ZONE = 'America/La_Paz';

    private ?string $previousPgtz = null;

    protected function setUp(): void
    {
        parent::setUp();

        $value = getenv('PGTZ');
        $this->previousPgtz = $value === false ? null : $value;
        putenv('PGTZ=' . self::SERVER_ZONE);
    }

    protected function tearDown(): void
    {
        putenv($this->previousPgtz === null ? 'PGTZ' : 'PGTZ=' . $this->previousPgtz);

        parent::tearDown();
    }

    private function connect(array $overrides = []): PDO
    {
        return (new SciemPostgresConnector(true))->connect(
            array_merge(config('database.connections.pgsql'), $overrides)
        );
    }

    private function zone(PDO $pdo): string
    {
        return (string) $pdo->query('show timezone')->fetchColumn();
    }

    private function instantOf(PDO $pdo, string $naive): string
    {
        $statement = $pdo->prepare("select to_char(?::timestamptz at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS')");
        $statement->execute([$naive]);

        return (string) $statement->fetchColumn();
    }

    public function test_la_zona_de_la_conexion_es_la_de_la_aplicacion(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame(config('app.timezone'), config('database.connections.pgsql.timezone'));
    }

    public function test_la_sesion_queda_en_utc_aunque_el_servidor_use_la_zona_de_la_sede(): void
    {
        $this->assertSame('UTC', $this->zone($this->connect()));
    }

    public function test_sin_fijar_la_zona_la_sesion_heredaria_la_del_servidor(): void
    {
        // Control: demuestra que PGTZ llega al servidor y que, sin la configuración, la sesión sería La Paz.
        $this->assertSame(self::SERVER_ZONE, $this->zone($this->connect(['timezone' => null])));
    }

    public function test_una_fecha_en_utc_se_guarda_como_el_mismo_instante(): void
    {
        $this->assertSame('2026-12-09 14:00:00', $this->instantOf($this->connect(), '2026-12-09 14:00:00'));
        // Control: con la zona del servidor la misma cadena se leería como hora local, cuatro horas más tarde.
        $this->assertSame(
            '2026-12-09 18:00:00',
            $this->instantOf($this->connect(['timezone' => null]), '2026-12-09 14:00:00')
        );
    }

    public function test_la_conexion_de_laravel_tambien_esta_en_utc(): void
    {
        $this->assertSame('UTC', DB::selectOne('show timezone')->TimeZone);
    }
}
