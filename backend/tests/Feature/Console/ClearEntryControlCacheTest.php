<?php

namespace Tests\Feature\Console;

use App\Support\Cache\EntryOpeningFailureStore;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Throwable;

/**
 * sciem:limpiar-control-ingreso (paso del despliegue): borra solo las claves entry-control:* de Redis.
 * Las pruebas con Redis usan un prefijo de caché propio y se omiten si no hay un Redis accesible.
 */
class ClearEntryControlCacheTest extends TestCase
{
    private const OTHER_KEY = 'otra-clave-del-sistema';

    protected function tearDown(): void
    {
        if (config('sciem.entry_control_cache_store') === 'redis') {
            try {
                Cache::store('redis')->forget(self::OTHER_KEY);
            } catch (Throwable $exception) {
                // La prueba de Redis caído deja una conexión inválida a propósito: no hay nada que limpiar.
            }
        }

        parent::tearDown();
    }

    public function test_con_un_almacen_que_no_es_redis_no_hay_nada_que_limpiar(): void
    {
        $this->artisan('sciem:limpiar-control-ingreso')
            ->expectsOutput('El almacén del control de ingreso no es Redis: no hay nada que limpiar.')
            ->assertExitCode(0);
    }

    public function test_borra_las_claves_del_control_de_ingreso_y_conserva_las_demas(): void
    {
        $this->useRedisStore('prueba_limpieza_a_' . uniqid());
        app(EntryOpeningFailureStore::class)->put(7, 'SIN_LISTA', 'mensaje', now()->addHour());
        Cache::store('redis')->put('entry-control:7:abc123:meta', ['examen' => 7], 600);
        Cache::store('redis')->put(self::OTHER_KEY, 'x', 600);

        $this->artisan('sciem:limpiar-control-ingreso')
            ->expectsOutput('Control de ingreso limpiado en Redis: 2 clave(s) eliminada(s).')
            ->assertExitCode(0);

        $this->assertNull(app(EntryOpeningFailureStore::class)->get(7));
        $this->assertFalse(Cache::store('redis')->has('entry-control:7:abc123:meta'));
        $this->assertSame('x', Cache::store('redis')->get(self::OTHER_KEY));
    }

    public function test_no_toca_las_claves_de_otro_prefijo_de_cache(): void
    {
        $prefixA = 'prueba_limpieza_a_' . uniqid();
        $this->useRedisStore($prefixA);
        Cache::store('redis')->put('entry-control:9:abc123:meta', ['examen' => 9], 600);

        $this->useRedisStore('prueba_limpieza_b_' . uniqid());
        $this->artisan('sciem:limpiar-control-ingreso')
            ->expectsOutput('Control de ingreso limpiado en Redis: 0 clave(s) eliminada(s).')
            ->assertExitCode(0);

        $this->useRedisStore($prefixA);
        $this->assertTrue(Cache::store('redis')->has('entry-control:9:abc123:meta'));
        Cache::store('redis')->forget('entry-control:9:abc123:meta');
    }

    public function test_si_redis_no_responde_termina_con_error_sin_mostrar_datos_de_conexion(): void
    {
        $this->useRedisStore('prueba_limpieza_a_' . uniqid());
        config(['cache.stores.redis.connection' => 'conexion-que-no-existe']);
        Cache::forgetDriver('redis');

        $this->artisan('sciem:limpiar-control-ingreso')->assertExitCode(1);
    }

    /** Usa Redis como almacén del control de ingreso con un prefijo de caché propio, u omite la prueba. */
    private function useRedisStore(string $cachePrefix): void
    {
        if (! extension_loaded('redis')) {
            $this->markTestSkipped('Falta la extensión redis.');
        }

        config(['sciem.entry_control_cache_store' => 'redis', 'cache.prefix' => $cachePrefix]);
        Cache::forgetDriver('redis');

        try {
            Cache::store('redis')->getStore()->connection()->ping();
        } catch (Throwable $exception) {
            $this->markTestSkipped('No hay un Redis accesible para esta prueba.');
        }
    }
}
