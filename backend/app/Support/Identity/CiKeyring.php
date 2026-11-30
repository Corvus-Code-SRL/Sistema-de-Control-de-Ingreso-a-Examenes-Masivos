<?php

namespace App\Support\Identity;

use RuntimeException;

/**
 * Las dos claves del CI (RNF de CI cifrado): una para la huella HMAC y otra para el cifrado reversible.
 *
 * Reglas: cada una de 32 bytes aleatorios, distinta de la otra y distinta de APP_KEY. Viven solo en el .env
 * del servidor (SCIEM_CI_HMAC_CLAVE y SCIEM_CI_CIFRADO_CLAVE) y se generan con php artisan sciem:claves-ci.
 *
 * Se revisan al usarlas, no al construir. El arranque de la aplicación (fuera de pruebas) llama a assertUsable()
 * para fallar pronto y con un mensaje claro; los comandos que no necesitan claves se exceptúan allí.
 */
final class CiKeyring
{
    public const KEY_BYTES = 32;

    private string $hmacRaw;

    private string $cipherRaw;

    private string $appKeyRaw;

    /** @var array{hmac: string, cipher: string}|null */
    private ?array $keys = null;

    /**
     * @param string $hmacKey   SCIEM_CI_HMAC_CLAVE, en crudo o con el prefijo «base64:».
     * @param string $cipherKey SCIEM_CI_CIFRADO_CLAVE, igual.
     * @param string $appKey    APP_KEY, solo para impedir que se reutilice.
     */
    public function __construct(string $hmacKey, string $cipherKey, string $appKey = '')
    {
        $this->hmacRaw = $hmacKey;
        $this->cipherRaw = $cipherKey;
        $this->appKeyRaw = $appKey;
    }

    public function hmacKey(): string
    {
        return $this->keys()['hmac'];
    }

    public function cipherKey(): string
    {
        return $this->keys()['cipher'];
    }

    /** Valida las dos claves sin esperar al primer uso (arranque y verificación previa al deploy). */
    public function assertUsable(): void
    {
        $this->keys();
    }

    /** Nueva clave aleatoria, lista para el .env. */
    public static function generate(): string
    {
        return 'base64:' . base64_encode(random_bytes(self::KEY_BYTES));
    }

    /** @return array{hmac: string, cipher: string} */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $hmac = self::decode($this->hmacRaw);
        $cipher = self::decode($this->cipherRaw);
        $appKey = self::decode($this->appKeyRaw);

        if (strlen($hmac) !== self::KEY_BYTES) {
            throw new RuntimeException('Falta SCIEM_CI_HMAC_CLAVE o no tiene 32 bytes. Genérela con php artisan sciem:claves-ci.');
        }

        if (strlen($cipher) !== self::KEY_BYTES) {
            throw new RuntimeException('Falta SCIEM_CI_CIFRADO_CLAVE o no tiene 32 bytes. Genérela con php artisan sciem:claves-ci.');
        }

        if (hash_equals($hmac, $cipher)) {
            throw new RuntimeException('SCIEM_CI_HMAC_CLAVE y SCIEM_CI_CIFRADO_CLAVE deben ser distintas.');
        }

        if ($appKey !== '' && (hash_equals($appKey, $hmac) || hash_equals($appKey, $cipher))) {
            throw new RuntimeException('Las claves del CI no pueden ser iguales a APP_KEY.');
        }

        return $this->keys = ['hmac' => $hmac, 'cipher' => $cipher];
    }

    private static function decode(string $key): string
    {
        if (strncmp($key, 'base64:', 7) === 0) {
            $decoded = base64_decode(substr($key, 7), true);

            return $decoded === false ? '' : $decoded;
        }

        return $key;
    }
}
