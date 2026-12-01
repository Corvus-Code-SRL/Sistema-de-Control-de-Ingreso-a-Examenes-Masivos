<?php

namespace App\Support\Cache;

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Redis;
use RuntimeException;

/**
 * Borra del Redis del control de ingreso las claves `entry-control:*` (snapshot de cada examen, banderas
 * de distribución suspendida y motivo de apertura fallida).
 *
 * Se usa tras desplegar una versión nueva: Redis conserva sus datos entre despliegues (AOF) y un snapshot
 * armado por la versión anterior podría tener otra forma. El control de ingreso lo reconstruye solo.
 *
 * Recorre con SCAN, en lotes: nunca KEYS ni FLUSHALL, que bloquearían Redis o borrarían claves ajenas
 * (sesiones, límites de peticiones, locks).
 */
class EntryControlCacheCleaner
{
    /**
     * Debe coincidir con el prefijo que escriben EntryControlSnapshotService, DistributionSuspensionFlag
     * y EntryOpeningFailureStore.
     */
    public const KEY_PREFIX = 'entry-control';

    /** Claves que Redis revisa por vuelta de SCAN: un lote pequeño no bloquea al servidor. */
    private const SCAN_BATCH = 200;

    /** Indica si el almacén del control de ingreso es Redis; con otro (pruebas, desarrollo) no hay nada que limpiar. */
    public function supported(): bool
    {
        return $this->store() instanceof RedisStore;
    }

    /**
     * Elimina las claves y devuelve cuántas borró. Respeta el prefijo de caché de la aplicación y el prefijo
     * del cliente Redis, de modo que solo toca las claves de este sistema.
     *
     * @throws RuntimeException si el almacén no es Redis o el cliente no es phpredis
     */
    public function clear(): int
    {
        $store = $this->store();

        if (! $store instanceof RedisStore) {
            throw new RuntimeException('El almacén del control de ingreso no es Redis.');
        }

        $client = $store->connection()->client();

        if (! $client instanceof Redis) {
            throw new RuntimeException('La limpieza requiere el cliente phpredis (REDIS_CLIENT=phpredis).');
        }

        // phpredis antepone su prefijo a las claves de cada comando, pero no al patrón de SCAN, y las claves
        // que devuelve SCAN lo traen puesto: se agrega al patrón y se quita antes de borrar.
        $clientPrefix = (string) $client->getOption(Redis::OPT_PREFIX);
        $pattern = $clientPrefix . addcslashes($store->getPrefix() . self::KEY_PREFIX, '*?[]\\') . ':*';

        $client->setOption(Redis::OPT_SCAN, (string) Redis::SCAN_RETRY);

        $deleted = 0;
        $cursor = null;

        while (($found = $client->scan($cursor, $pattern, self::SCAN_BATCH)) !== false) {
            $keys = array_map(
                static fn (string $key): string => substr($key, strlen($clientPrefix)),
                $found
            );

            if ($keys !== []) {
                $deleted += (int) $client->del($keys);
            }
        }

        return $deleted;
    }

    private function store(): object
    {
        return Cache::store((string) config('sciem.entry_control_cache_store', 'redis'))->getStore();
    }
}
